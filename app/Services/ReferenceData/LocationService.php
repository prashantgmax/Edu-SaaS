<?php

namespace App\Services\ReferenceData;

use App\Models\Location;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Location Master — address reference only (C-02; permission
 * locations.manage). State → district → PIN code.
 *
 *  - Names are unique within their parent (case-insensitive, enforced by MySQL).
 *  - Re-adding a place that was deleted restores the old row.
 *  - PIN codes are fixed once created (addresses refer to them); delete an
 *    unused one and add the correct PIN instead.
 *  - A place with children, or a PIN used by a member address, cannot be
 *    deleted — deactivate it instead.
 */
final class LocationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name_en?: ?string, name_hi?: ?string, pin_code?: ?string}  $data
     *
     * @throws AdminActionDenied
     */
    public function create(?Location $parent, array $data, User $actor): Location
    {
        $level = Location::levelUnder($parent) ?? throw new AdminActionDenied('admin.locations.errors.no_children');

        $attributes = $level === Location::LEVEL_PIN_CODE
            ? ['code' => (string) $data['pin_code'], 'name_en' => (string) $data['pin_code'], 'name_hi' => null]
            : ['code' => null, 'name_en' => (string) $data['name_en'], 'name_hi' => self::blankToNull($data['name_hi'] ?? null)];

        try {
            return DB::transaction(function () use ($parent, $level, $attributes, $actor): Location {
                $existing = $this->findSibling($level, $parent?->getKey(), $attributes)->lockForUpdate()->first();

                if ($existing !== null && ! $existing->trashed()) {
                    throw new AdminActionDenied('admin.locations.errors.duplicate');
                }

                if ($existing !== null) {
                    $existing->forceFill(['is_active' => true] + ($attributes['name_hi'] !== null ? ['name_hi' => $attributes['name_hi']] : []));
                    $existing->restore();
                    $this->audit->record('locations', 'location.restored', $existing, new: $this->values($existing), actor: $actor);

                    return $existing;
                }

                $location = (new Location)->forceFill($attributes + [
                    'parent_id' => $parent?->getKey(),
                    'level' => $level,
                    'is_active' => true,
                ]);
                $location->save();

                $this->audit->record('locations', 'location.created', $location, new: $this->values($location), actor: $actor);

                return $location;
            });
        } catch (UniqueConstraintViolationException) {
            throw new AdminActionDenied('admin.locations.errors.duplicate');
        }
    }

    /**
     * Rename a state or district (PIN codes are fixed).
     *
     * @param  array{name_en: string, name_hi?: ?string}  $data
     *
     * @throws AdminActionDenied
     */
    public function update(Location $location, array $data, User $actor): Location
    {
        if ($location->level === Location::LEVEL_PIN_CODE) {
            throw new AdminActionDenied('admin.locations.errors.pin_fixed');
        }

        try {
            return DB::transaction(function () use ($location, $data, $actor): Location {
                $old = $this->values($location);

                $location->forceFill([
                    'name_en' => $data['name_en'],
                    'name_hi' => self::blankToNull($data['name_hi'] ?? null),
                ])->save();

                $new = $this->values($location);
                if ($old !== $new) {
                    $this->audit->record('locations', 'location.updated', $location, old: $old, new: $new, actor: $actor);
                }

                return $location;
            });
        } catch (UniqueConstraintViolationException) {
            throw new AdminActionDenied('admin.locations.errors.duplicate');
        }
    }

    public function setActive(Location $location, bool $active, User $actor): void
    {
        if ($location->is_active === $active) {
            return;
        }

        $location->forceFill(['is_active' => $active])->save();

        $this->audit->record('locations', $active ? 'location.activated' : 'location.deactivated', $location,
            old: ['is_active' => ! $active], new: ['is_active' => $active], actor: $actor);
    }

    /**
     * @throws AdminActionDenied
     */
    public function delete(Location $location, User $actor): void
    {
        DB::transaction(function () use ($location, $actor): void {
            if ($location->children()->exists()) {
                throw new AdminActionDenied('admin.locations.errors.has_children');
            }

            if ($location->isInUse()) {
                throw new AdminActionDenied('admin.locations.errors.in_use');
            }

            $old = $this->values($location);
            $location->delete();

            $this->audit->record('locations', 'location.deleted', $location, old: $old, actor: $actor);
        });
    }

    /**
     * The row (deleted or not) that a new place would clash with.
     *
     * @param  array{code: ?string, name_en: string}  $attributes
     * @return Builder<Location>
     */
    private function findSibling(string $level, ?int $parentId, array $attributes): Builder
    {
        return Location::withTrashed()
            ->where('level', $level)
            ->when($parentId === null, fn (Builder $q) => $q->whereNull('parent_id'), fn (Builder $q) => $q->where('parent_id', $parentId))
            ->when($level === Location::LEVEL_PIN_CODE,
                fn (Builder $q) => $q->where('code', $attributes['code']),
                fn (Builder $q) => $q->where('name_en', $attributes['name_en'])); // case-insensitive collation, like the unique key
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Location $location): array
    {
        return [
            'level' => $location->level,
            'parent_id' => $location->parent_id,
            // Not "code": that key is on the logging redaction list (OTP codes).
            'location_code' => $location->code,
            'name_en' => $location->name_en,
            'name_hi' => $location->name_hi,
            'is_active' => $location->is_active,
        ];
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}

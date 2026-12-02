<?php

namespace App\Models;

use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Location Master — ADDRESS REFERENCE ONLY (C-02): state → district → PIN code.
 * Never used for permissions, election scope or reports.
 *
 * MySQL enforces the level list, the parent rule, the PIN format and unique
 * names per parent (migration 2026_11_29_230100).
 */
class Location extends Model
{
    use HasBilingualAttributes, HasFactory, SoftDeletes;

    public const LEVEL_STATE = 'state';

    public const LEVEL_DISTRICT = 'district';

    public const LEVEL_PIN_CODE = 'pin_code';

    public const LEVELS = [self::LEVEL_STATE, self::LEVEL_DISTRICT, self::LEVEL_PIN_CODE];

    /** Indian PIN code: six digits, the first 1–9. */
    public const PIN_PATTERN = '/^[1-9][0-9]{5}$/';

    protected $fillable = ['parent_id', 'level', 'code', 'name_en', 'name_hi', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The level of a child of this location, or null for a PIN code (leaf).
     */
    public function childLevel(): ?string
    {
        return match ($this->level) {
            self::LEVEL_STATE => self::LEVEL_DISTRICT,
            self::LEVEL_DISTRICT => self::LEVEL_PIN_CODE,
            default => null,
        };
    }

    public static function levelUnder(?self $parent): ?string
    {
        return $parent === null ? self::LEVEL_STATE : $parent->childLevel();
    }

    /**
     * Name shown to people: the PIN for PIN rows, otherwise the localized name.
     */
    public function label(?string $locale = null): string
    {
        return $this->level === self::LEVEL_PIN_CODE ? (string) $this->code : (string) $this->localized('name', $locale);
    }

    /**
     * State → district → PIN, root first (this location included).
     *
     * @return list<self>
     */
    public function ancestry(): array
    {
        $chain = [];
        $node = $this;
        while ($node !== null && count($chain) < 3) {
            array_unshift($chain, $node);
            $node = $node->parent_id === null ? null : self::withTrashed()->find($node->parent_id);
        }

        return $chain;
    }

    /**
     * Active PIN rows for a PIN code whose district and state are active too,
     * with district and state loaded. A PIN can belong to more than one
     * district, so several rows may match (C-02: address reference only).
     *
     * @return Collection<int, self>
     */
    public static function lookupPin(string $pin): Collection
    {
        if (preg_match(self::PIN_PATTERN, $pin) !== 1) {
            return new Collection;
        }

        return self::query()
            ->where('level', self::LEVEL_PIN_CODE)
            ->where('code', $pin)
            ->where('is_active', true)
            ->whereHas('parent', fn (Builder $district) => $district->where('is_active', true)
                ->whereHas('parent', fn (Builder $state) => $state->where('is_active', true)))
            ->with('parent.parent')
            ->orderBy('id')
            ->get();
    }

    public function isInUse(): bool
    {
        return $this->level === self::LEVEL_PIN_CODE
            && MemberAddress::query()->where('location_id', $this->getKey())->exists();
    }
}

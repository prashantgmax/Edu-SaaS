<?php

namespace App\Services\ReferenceData;

use App\Models\MasterOption;
use App\Models\User;
use App\Services\Admin\AdminActionDenied;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Dropdown masters (SRS §4.1; permission masters.manage). Values are
 * business decisions (BD-41) — this service only records what an
 * administrator enters. Saving a value confirms it (clears the placeholder
 * flag). Values in use can be deactivated but not deleted.
 */
final class MasterOptionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{code: string, name_en: string, name_hi: string, sort_order?: ?int}  $data
     */
    public function create(string $type, array $data, User $actor): MasterOption
    {
        return DB::transaction(function () use ($type, $data, $actor): MasterOption {
            $option = (new MasterOption)->forceFill([
                'type' => $type,
                'code' => $data['code'],
                'name_en' => $data['name_en'],
                'name_hi' => $data['name_hi'],
                'sort_order' => $data['sort_order'] ?? 0,
                'is_active' => true,
                'is_placeholder' => false,
            ]);
            $option->save();

            $this->audit->record('masters', 'master.created', $option, new: $this->values($option), actor: $actor);

            return $option;
        });
    }

    /**
     * @param  array{name_en: string, name_hi: string, sort_order?: ?int}  $data
     */
    public function update(MasterOption $option, array $data, User $actor): MasterOption
    {
        return DB::transaction(function () use ($option, $data, $actor): MasterOption {
            $old = $this->values($option);

            $option->forceFill([
                'name_en' => $data['name_en'],
                'name_hi' => $data['name_hi'],
                'sort_order' => $data['sort_order'] ?? 0,
                'is_placeholder' => false,
            ])->save();

            $new = $this->values($option);
            if ($old !== $new) {
                $this->audit->record('masters', 'master.updated', $option, old: $old, new: $new, actor: $actor);
            }

            return $option;
        });
    }

    public function setActive(MasterOption $option, bool $active, User $actor): void
    {
        if ($option->is_active === $active) {
            return;
        }

        $option->forceFill(['is_active' => $active])->save();

        $this->audit->record('masters', $active ? 'master.activated' : 'master.deactivated', $option,
            old: ['is_active' => ! $active], new: ['is_active' => $active], actor: $actor);
    }

    /**
     * @throws AdminActionDenied when a member record uses the value
     */
    public function delete(MasterOption $option, User $actor): void
    {
        DB::transaction(function () use ($option, $actor): void {
            if ($option->isInUse()) {
                throw new AdminActionDenied('admin.masters.errors.in_use');
            }

            $old = $this->values($option);
            $option->delete();

            $this->audit->record('masters', 'master.deleted', $option, old: $old, actor: $actor);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function values(MasterOption $option): array
    {
        return [
            'type' => $option->type,
            // Not "code": that key is on the logging redaction list (OTP codes).
            'option_code' => $option->code,
            'name_en' => $option->name_en,
            'name_hi' => $option->name_hi,
            'sort_order' => $option->sort_order,
            'is_active' => $option->is_active,
            'is_placeholder' => $option->is_placeholder,
        ];
    }
}

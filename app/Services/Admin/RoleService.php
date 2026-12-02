<?php

namespace App\Services\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Editing which permissions a role holds (permission roles.manage).
 *
 * Privilege-escalation guards:
 *  - Super Admin's grants are fixed (always every permission);
 *  - member / candidate roles hold no permissions (ownership-based access);
 *  - nobody can edit the role they hold themselves;
 *  - nobody can GRANT a permission they do not hold themselves;
 *  - only permission slugs from the catalog are accepted.
 * Every change is audited with the before / after lists.
 */
final class RoleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public static function isEditable(Role $role): bool
    {
        return $role->is_admin_role && $role->slug !== Role::SUPER_ADMIN;
    }

    /**
     * @param  list<string>  $slugs
     *
     * @throws AdminActionDenied
     */
    public function updatePermissions(Role $role, array $slugs, User $actor): void
    {
        if (! self::isEditable($role)) {
            throw new AdminActionDenied('admin.errors.role_not_editable');
        }

        if ($actor->role_id === $role->getKey()) {
            throw new AdminActionDenied('admin.errors.own_role');
        }

        $slugs = array_values(array_unique($slugs));
        foreach ($slugs as $slug) {
            if (! PermissionCatalog::has($slug)) {
                throw new AdminActionDenied('admin.errors.unknown_permission');
            }
        }

        DB::transaction(function () use ($role, $slugs, $actor): void {
            $before = $role->permissions()->orderBy('slug')->pluck('slug')->all();
            $added = array_values(array_diff($slugs, $before));

            foreach ($added as $slug) {
                if (! $actor->hasPermission($slug)) {
                    throw new AdminActionDenied('admin.errors.escalation');
                }
            }

            $ids = Permission::query()->whereIn('slug', $slugs)->pluck('id');
            $role->permissions()->syncWithPivotValues($ids, ['created_at' => now()]);

            $after = $role->permissions()->orderBy('slug')->pluck('slug')->all();
            if ($before !== $after) {
                $this->audit->record('roles', 'role.permissions_changed', $role,
                    old: ['permissions' => $before],
                    new: ['permissions' => $after, 'added' => $added, 'removed' => array_values(array_diff($before, $after))],
                    actor: $actor);
            }
        });
    }
}

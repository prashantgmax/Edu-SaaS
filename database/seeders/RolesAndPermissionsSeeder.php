<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Rbac\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the five SRS §3 roles and the permission catalog (config/rbac.php).
 *
 * - Creates missing roles / permissions only; never deletes anything.
 * - Super Admin always holds EVERY permission (new ones are added).
 * - Other roles receive their PROPOSED default grants only when the role is
 *   created here, so re-seeding never re-adds a grant Super Admin removed.
 *   (Existing installations got them once via migration 2026_11_29_220100.)
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (PermissionCatalog::grouped() as $group => $slugs) {
                foreach ($slugs as $slug) {
                    $permission = Permission::query()->firstOrNew(['slug' => $slug]);
                    if (! $permission->exists) {
                        $permission->forceFill(['group' => $group])->save();
                    }
                }
            }

            foreach ((array) config('rbac.roles') as $slug => $definition) {
                $role = Role::query()->firstOrNew(['slug' => $slug]);
                $isNew = ! $role->exists;

                if ($isNew) {
                    $role->forceFill([
                        'is_system' => true,
                        'is_admin_role' => (bool) ($definition['admin_panel'] ?? false),
                    ])->save();
                }

                if ($isNew || $slug === Role::SUPER_ADMIN) {
                    self::grant($role, PermissionCatalog::defaultGrants($slug));
                }
            }
        });
    }

    /**
     * Add (never remove) the given permission slugs to a role.
     *
     * @param  list<string>  $slugs
     */
    public static function grant(Role $role, array $slugs): void
    {
        if ($slugs === []) {
            return;
        }

        $ids = Permission::query()->whereIn('slug', $slugs)->pluck('id');
        $role->permissions()->syncWithPivotValues($ids, ['created_at' => now()], false);
    }
}

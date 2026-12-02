<?php

use App\Models\Role;
use App\Support\Rbac\PermissionCatalog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Phase 4 data migration (runs exactly once per database).
 *
 * Installations seeded in Phase 2 have the Election Officer and Verification
 * Officer roles with no permissions. This gives those roles the PROPOSED
 * default grants from config/rbac.php — but only if the role still has no
 * permissions at all, so nothing an administrator configured is touched.
 * On a fresh database the roles do not exist yet; the seeder grants them.
 *
 * down() is intentionally a no-op: by then administrators may have edited
 * the grants, and removing them could lock officers out of their work.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([Role::ELECTION_OFFICER, Role::VERIFICATION_OFFICER] as $slug) {
            $role = Role::query()->where('slug', $slug)->first();

            if ($role !== null && $role->permissions()->count() === 0) {
                RolesAndPermissionsSeeder::grant($role, PermissionCatalog::defaultGrants($slug));
            }
        }
    }

    public function down(): void
    {
        // Intentionally left blank (see class comment).
    }
};

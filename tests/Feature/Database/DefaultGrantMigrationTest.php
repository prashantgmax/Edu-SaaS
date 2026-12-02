<?php

namespace Tests\Feature\Database;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 4 data migration: existing installations (seeded in Phase 2 with
 * empty officer roles) get the proposed default grants once; roles an
 * administrator already configured are never touched.
 */
class DefaultGrantMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function runMigration(): void
    {
        $migration = require database_path('migrations/2026_11_29_220100_apply_proposed_default_role_grants.php');
        $migration->up();
    }

    /**
     * @return list<string>
     */
    private function grants(string $slug): array
    {
        return Role::query()->where('slug', $slug)->firstOrFail()->permissions()->pluck('slug')->all();
    }

    public function test_empty_officer_roles_receive_the_proposed_defaults(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        foreach ([Role::ELECTION_OFFICER, Role::VERIFICATION_OFFICER] as $slug) {
            Role::query()->where('slug', $slug)->firstOrFail()->permissions()->detach();
        }

        $this->runMigration();

        foreach ([Role::ELECTION_OFFICER, Role::VERIFICATION_OFFICER] as $slug) {
            $this->assertEqualsCanonicalizing(config("rbac.default_grants.{$slug}"), $this->grants($slug));
        }
        $this->assertSame([], $this->grants(Role::MEMBER));
    }

    public function test_configured_roles_are_left_alone(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $officer = Role::query()->where('slug', Role::ELECTION_OFFICER)->firstOrFail();
        $officer->permissions()->sync([Permission::query()->where('slug', 'elections.view')->value('id')]);

        $this->runMigration();

        $this->assertSame(['elections.view'], $this->grants(Role::ELECTION_OFFICER));
    }

    public function test_it_is_a_no_op_when_roles_do_not_exist_yet(): void
    {
        $this->runMigration();

        $this->assertSame(0, Role::query()->count());
    }
}

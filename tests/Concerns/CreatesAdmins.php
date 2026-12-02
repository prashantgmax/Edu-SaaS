<?php

namespace Tests\Concerns;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * Seeds roles + permissions and creates administrator accounts per role.
 */
trait CreatesAdmins
{
    protected function seedRbac(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    protected function superAdmin(array $attributes = []): User
    {
        return User::factory()->withRole(Role::SUPER_ADMIN)->withMobile()->create($attributes);
    }

    protected function electionOfficer(array $attributes = []): User
    {
        return User::factory()->withRole(Role::ELECTION_OFFICER)->withMobile()->create($attributes);
    }

    protected function verificationOfficer(array $attributes = []): User
    {
        return User::factory()->withRole(Role::VERIFICATION_OFFICER)->withMobile()->create($attributes);
    }

    protected function member(array $attributes = []): User
    {
        return User::factory()->withMobile()->create($attributes);
    }
}

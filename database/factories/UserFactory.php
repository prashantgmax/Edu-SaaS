<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Test data only. The factory password is a throwaway value for automated
 * tests; real accounts never get a hardcoded password.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'mobile' => null,
            'mobile_verified_at' => null,
            'password' => static::$password ??= Hash::make('password'),
            'password_changed_at' => null,
            'role_id' => null,
            'locale' => 'en',
            'account_status' => 'active',
            'last_login_at' => null,
            'deactivated_at' => null,
            'terms_accepted_at' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['email_verified_at' => null]);
    }

    /**
     * A verified Indian mobile number in E.164 form.
     */
    public function withMobile(): static
    {
        return $this->state(fn (array $attributes) => [
            'mobile' => '+91'.fake()->unique()->numerify('9#########'),
            'mobile_verified_at' => now(),
        ]);
    }

    /**
     * An admin-panel account with the given role slug.
     */
    public function withRole(string $slug): static
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => Role::query()->firstOrCreate(
                ['slug' => $slug],
                ['is_system' => true, 'is_admin_role' => (bool) config("rbac.roles.{$slug}.admin_panel")],
            )->getKey(),
        ]);
    }
}

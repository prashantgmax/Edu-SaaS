<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Creates the first Super Admin from config('eams.super_admin') (SUPER_ADMIN_*
 * environment variables). There is no hardcoded account or password.
 *
 * - Nothing configured → skipped.
 * - Invalid configuration → fails loudly (never a weak or partial account).
 * - Account already exists → its password is NEVER changed; the Super Admin
 *   role is attached only if the account has no role yet.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $config = (array) config('eams.super_admin');
        $email = trim((string) ($config['email'] ?? ''));

        if ($email === '') {
            $this->command?->warn('SuperAdminSeeder skipped: SUPER_ADMIN_EMAIL is not set.');

            return;
        }

        $role = Role::query()->where('slug', Role::SUPER_ADMIN)->firstOrFail();
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            if ($existing->role_id === null) {
                $existing->forceFill(['role_id' => $role->getKey()])->save();
                $this->command?->info('Existing account given the Super Admin role (password unchanged).');
            } elseif ($existing->role_id !== $role->getKey()) {
                $this->command?->warn('SuperAdminSeeder: an account with SUPER_ADMIN_EMAIL already has another role; not changed.');
            }

            return;
        }

        $validator = Validator::make($config, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'mobile' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => ['required', 'string', 'min:12', 'max:128'],
        ]);

        if ($validator->fails()) {
            // Field names only — never echo the values (the password is among them).
            throw new RuntimeException('SuperAdminSeeder: invalid SUPER_ADMIN_* settings: '
                .implode(', ', array_keys($validator->errors()->toArray())).'.');
        }

        $user = new User([
            'name' => $config['name'],
            'email' => $email,
            'mobile' => ($config['mobile'] ?? '') !== '' ? $config['mobile'] : null,
            'password' => $config['password'],   // hashed by the model cast
        ]);
        $user->forceFill([
            'role_id' => $role->getKey(),
            'account_status' => 'active',
            'locale' => 'en',
        ])->save();

        $this->command?->info('Super Admin account created. Remove SUPER_ADMIN_PASSWORD from .env now.');
    }
}

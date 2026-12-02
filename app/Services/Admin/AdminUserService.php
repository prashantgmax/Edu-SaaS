<?php

namespace App\Services\Admin;

use App\Enums\OtpPurpose;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AdminMfaService;
use App\Services\Auth\SessionInvalidator;
use App\Services\Otp\OtpService;
use App\Support\LoginIdentifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Administrator account management (Super Admin, permission admins.manage).
 *
 * Safety rules:
 *  - at least one ACTIVE Super Admin must always remain (row-locked check);
 *  - no administrator can change their own role or deactivate themselves;
 *  - only admin roles (Super Admin / Election Officer / Verification Officer)
 *    can be given here; member accounts are not managed here.
 *
 * New accounts get a random password nobody knows; the administrator sets
 * their own password with "Forgot password" (OTP), so no password is ever
 * shared. Every change is audited (no password values are recorded).
 */
final class AdminUserService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SessionInvalidator $sessions,
        private readonly OtpService $otp,
    ) {}

    /**
     * @param  array{name: string, email: string, mobile: ?string, role: string}  $data
     */
    public function create(array $data, User $actor): User
    {
        $role = $this->adminRole($data['role']);

        return DB::transaction(function () use ($data, $role, $actor): User {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'mobile' => $data['mobile'] ?? null,
                'password' => Str::password(40),
            ]);
            $user->forceFill([
                'role_id' => $role->getKey(),
                'account_status' => User::STATUS_ACTIVE,
                'locale' => app()->getLocale(),
                'remember_token' => Str::random(60),
            ])->save();

            $this->audit->record('admins', 'admin.created', $user,
                new: ['name' => $user->name, 'email' => $user->email, 'mobile' => $user->mobile, 'role' => $role->slug],
                actor: $actor);

            return $user;
        });
    }

    /**
     * @param  array{name: string, mobile: ?string, role: string}  $data
     *
     * @throws AdminActionDenied
     */
    public function update(User $target, array $data, User $actor): User
    {
        $this->assertAdministrator($target);
        $role = $this->adminRole($data['role']);

        return DB::transaction(function () use ($target, $data, $role, $actor): User {
            $roleChanges = $target->role_id !== $role->getKey();

            if ($roleChanges) {
                if ($target->is($actor)) {
                    throw new AdminActionDenied('admin.errors.self_action');
                }
                if ($target->isSuperAdmin()) {
                    $this->assertAnotherActiveSuperAdmin($target);
                }
            }

            $old = ['name' => $target->name, 'mobile' => $target->mobile, 'role' => $target->role?->slug];

            $target->fill(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null]);
            $target->forceFill(['role_id' => $role->getKey()])->save();
            $target->flushPermissionCache();

            $new = ['name' => $target->name, 'mobile' => $target->mobile, 'role' => $role->slug];
            if ($old !== $new) {
                $this->audit->record('admins', $roleChanges ? 'admin.role_changed' : 'admin.updated', $target,
                    old: $old, new: $new, actor: $actor);
            }

            return $target;
        });
    }

    /**
     * @throws AdminActionDenied
     */
    public function deactivate(User $target, User $actor, ?string $reason = null): void
    {
        $this->assertAdministrator($target);

        if ($target->is($actor)) {
            throw new AdminActionDenied('admin.errors.self_action');
        }

        DB::transaction(function () use ($target, $actor, $reason): void {
            if ($target->isSuperAdmin()) {
                $this->assertAnotherActiveSuperAdmin($target);
            }

            $target->forceFill(['account_status' => User::STATUS_INACTIVE, 'deactivated_at' => now()])->save();
            $this->sessions->invalidate($target);

            $this->audit->record('admins', 'admin.deactivated', $target,
                old: ['account_status' => User::STATUS_ACTIVE], new: ['account_status' => User::STATUS_INACTIVE],
                reason: $reason, actor: $actor);
        });
    }

    public function reactivate(User $target, User $actor): void
    {
        $this->assertAdministrator($target);

        $target->forceFill(['account_status' => User::STATUS_ACTIVE, 'deactivated_at' => null])->save();

        $this->audit->record('admins', 'admin.reactivated', $target,
            old: ['account_status' => User::STATUS_INACTIVE], new: ['account_status' => User::STATUS_ACTIVE], actor: $actor);
    }

    /**
     * "Reset MFA" for the interim OTP-based MFA (BD-33): cancels any open
     * MFA challenge and clears login lockouts for the account, so the
     * administrator can start a clean sign-in. (With a TOTP method this would
     * also remove the enrolled authenticator.)
     */
    public function resetMfa(User $target, User $actor): void
    {
        $this->assertAdministrator($target);

        $this->otp->cancel(OtpPurpose::AdminMfa, AdminMfaService::identifier($target));

        foreach (array_filter([$target->email, $target->mobile]) as $identifier) {
            $hash = LoginIdentifier::parse($identifier)->hash();
            RateLimiter::clear("login-lock:admin:{$hash}");
        }

        $this->audit->record('admins', 'admin.mfa_reset', $target, actor: $actor);
    }

    /**
     * @throws AdminActionDenied
     */
    private function assertAnotherActiveSuperAdmin(User $target): void
    {
        $superAdminRoleId = Role::query()->where('slug', Role::SUPER_ADMIN)->value('id');

        $others = User::query()
            ->where('role_id', $superAdminRoleId)
            ->where('account_status', User::STATUS_ACTIVE)
            ->whereKeyNot($target->getKey())
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw new AdminActionDenied('admin.errors.last_super_admin');
        }
    }

    /**
     * @throws AdminActionDenied
     */
    private function assertAdministrator(User $target): void
    {
        if (! $target->isAdministrator()) {
            throw new AdminActionDenied('admin.errors.not_admin_account');
        }
    }

    /**
     * @throws AdminActionDenied
     */
    private function adminRole(string $slug): Role
    {
        $role = Role::query()->where('slug', $slug)->where('is_admin_role', true)->first();

        if ($role === null) {
            throw new AdminActionDenied('admin.errors.role_not_assignable');
        }

        return $role;
    }
}

<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Login account for members and administrators.
 *
 * Administrators have a role_id (Super Admin / Election Officer / Verification
 * Officer). Members are users with a `members` row; "Candidate" is derived
 * from a member's nomination (C-07). Admin and member accounts are separate
 * by default (C-22).
 *
 * @property string $locale
 */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Per-instance cache of permission slugs (not an attribute, never persisted).
     *
     * @var list<string>|null
     */
    protected ?array $permissionCache = null;

    /**
     * role_id, account_status and verification timestamps are never mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'mobile',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public function isActive(): bool
    {
        return $this->account_status === self::STATUS_ACTIVE;
    }

    /**
     * Holds an admin-panel role (Super Admin / Election Officer / Verification Officer).
     */
    public function isAdministrator(): bool
    {
        return $this->role_id !== null && (bool) $this->role?->is_admin_role;
    }

    public function hasRole(string $slug): bool
    {
        return $this->role_id !== null && $this->role?->slug === $slug;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    /**
     * Whether this account's role grants the permission. Only ACTIVE
     * administrators hold permissions; members never do (their access is
     * ownership-based). Assignment scope is checked separately by policies.
     */
    public function hasPermission(string $slug): bool
    {
        return $this->isActive() && $this->isAdministrator() && in_array($slug, $this->permissionSlugs(), true);
    }

    /**
     * @return list<string>
     */
    public function permissionSlugs(): array
    {
        if ($this->permissionCache === null) {
            $this->permissionCache = $this->role_id === null
                ? []
                : Permission::query()
                    ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
                    ->where('role_permissions.role_id', $this->role_id)
                    ->pluck('permissions.slug')
                    ->all();
        }

        return $this->permissionCache;
    }

    /**
     * Forget cached permissions (after a role or grant change).
     */
    public function flushPermissionCache(): void
    {
        $this->permissionCache = null;
        $this->unsetRelation('role');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    public function adminAssignments(): HasMany
    {
        return $this->hasMany(AdminAssignment::class);
    }

    /**
     * Notifications use the member's chosen language.
     */
    public function preferredLocale(): string
    {
        return $this->locale ?: (string) config('app.locale', 'en');
    }

    /**
     * E.164 number for the WhatsApp channel (consent is checked in Phase 20).
     */
    public function routeNotificationForWhatsapp(): ?string
    {
        return $this->mobile;
    }
}

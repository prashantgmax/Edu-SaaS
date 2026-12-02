<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of the five SRS §3 roles. Labels: lang/{en,hi}/rbac.php.
 */
class Role extends Model
{
    public const SUPER_ADMIN = 'super_admin';

    public const ELECTION_OFFICER = 'election_officer';

    public const VERIFICATION_OFFICER = 'verification_officer';

    public const MEMBER = 'member';

    public const CANDIDATE = 'candidate';

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_admin_role' => 'boolean',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withPivot('created_at');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function label(): string
    {
        return __('rbac.roles.'.$this->slug);
    }
}

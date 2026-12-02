<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only login / logout / lockout / MFA events (SRS §18, Phase 3).
 */
class LoginLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $hidden = ['identifier_hash'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}

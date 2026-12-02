<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-time password challenge (Phase 3). Only HMACs are stored; the code is
 * never stored, logged or returned.
 */
class OtpVerification extends Model
{
    // context may hold a pending registration (incl. password HASH) — never serialized.
    protected $hidden = ['code_hash', 'identifier_hash', 'context', 'ip_address'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'send_count' => 'integer',
            'last_sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'consumed_at' => 'datetime',
            'context' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

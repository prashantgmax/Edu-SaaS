<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * VOTER SIDE. Short-lived, step-up-verified voting session (Phase 18).
 * Never referenced by, and never passed to, the ballot store.
 */
class VotingSession extends Model
{
    protected $hidden = ['session_token_hash', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return [
            'step_up_verified_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An approved nomination on the candidate list (SRS §9.2). "Candidate" is a
 * capability of a member, not a separate account (C-07).
 */
class Candidate extends Model
{
    use HasFactory;

    public const STATUS_APPROVED = 'approved';

    public const STATUS_WITHDRAWN = 'withdrawn';

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function electionPosition(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function nomination(): BelongsTo
    {
        return $this->belongsTo(Nomination::class);
    }

    public function ballotOption(): HasOne
    {
        return $this->hasOne(BallotOption::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(ElectionResult::class);
    }
}

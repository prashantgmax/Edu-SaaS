<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * VOTER SIDE. Records THAT a member voted in a contest — never WHAT they
 * chose (SRS §11.2). Has no relationship to BallotRecord, by design. Written
 * only by ParticipationLedger inside the cast transaction: a vote is recorded
 * once and never taken back.
 */
class VoterParticipation extends Model
{
    public const UPDATED_AT = null;

    protected $hidden = ['confirmation_reference_hash'];

    protected static function booted(): void
    {
        static::updating(function (self $row): void {
            $allowed = ['has_voted', 'voted_at', 'confirmation_reference_hash'];
            if ($row->getRawOriginal('has_voted') || array_diff(array_keys($row->getDirty()), $allowed) !== [] || ! $row->has_voted) {
                throw new LogicException('A recorded participation cannot be changed.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('A recorded participation cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'has_voted' => 'boolean',
            'voted_at' => 'datetime',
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

    public function voterEligibility(): BelongsTo
    {
        return $this->belongsTo(VoterEligibility::class);
    }
}

<?php

namespace App\Models;

use App\Support\Ballot\BallotId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * BALLOT SIDE — "Anonymous Ballot Store" (SRS §11.2, §18).
 *
 * Holds WHAT was chosen in a contest, never WHO chose it:
 *   - columns: id (random UUIDv4), election_id, election_position_id,
 *     ballot_option_id, integrity_hash — nothing else, no timestamps;
 *   - NO relationship to User, Member, VotingSession, VoterEligibility or
 *     VoterParticipation may ever be added (BallotSchemaTest enforces this);
 *   - immutable: Eloquent refuses updates and deletes;
 *   - fully guarded: written only by AnonymousBallotStore (Phase 17) inside
 *     the cast transaction, never via mass assignment, never from a queue.
 *
 * Never read or export ballots in insertion order; never log them.
 */
final class BallotRecord extends Model
{
    protected $table = 'ballot_records';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected static function booted(): void
    {
        self::creating(function (self $ballot): void {
            if ($ballot->getKey() === null) {
                $ballot->setAttribute($ballot->getKeyName(), BallotId::generate());
            }

            if (! BallotId::isValid((string) $ballot->getKey())) {
                throw new LogicException('Ballot ids must be random UUIDv4 values.');
            }
        });

        self::updating(function (): never {
            throw new LogicException('Ballot records are immutable.');
        });

        self::deleting(function (): never {
            throw new LogicException('Ballot records cannot be deleted.');
        });
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function electionPosition(): BelongsTo
    {
        return $this->belongsTo(ElectionPosition::class);
    }

    public function ballotOption(): BelongsTo
    {
        return $this->belongsTo(BallotOption::class);
    }
}

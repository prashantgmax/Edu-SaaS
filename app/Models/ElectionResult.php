<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Candidate-wise result of one contest (SRS §12). Written only by the counting
 * service. The numbers never change; before publication only an authorized
 * decision (winner, tie status) and the publication itself are written;
 * afterwards nothing (corrections: BD-30, undecided).
 */
class ElectionResult extends Model
{
    public const TIE_RESOLVED = 'resolved';

    public const TIE_PENDING = 'pending_authorized_decision';

    protected static function booted(): void
    {
        static::updating(function (self $row): void {
            if ($row->getRawOriginal('published_at') !== null || array_diff(array_keys($row->getDirty()), ['is_winner', 'tie_status', 'published_at', 'updated_at']) !== []) {
                throw new LogicException('A counted or published result cannot be changed.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('A result cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'votes' => 'integer',
            'rank' => 'integer',
            'is_winner' => 'boolean',
            'computed_at' => 'datetime',
            'published_at' => 'datetime',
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

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function ballotOption(): BelongsTo
    {
        return $this->belongsTo(BallotOption::class);
    }
}

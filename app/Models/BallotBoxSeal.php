<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * BALLOT SIDE. Sealed digest of one contest's ballots at voting close (Phase
 * 17). Made once; only the time of the last verification may be noted.
 */
class BallotBoxSeal extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $seal): void {
            if (array_diff(array_keys($seal->getDirty()), ['verified_at', 'updated_at']) !== []) {
                throw new LogicException('A ballot box seal cannot be changed.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('A ballot box seal cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'ballot_count' => 'integer',
            'sealed_at' => 'datetime',
            'verified_at' => 'datetime',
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
}

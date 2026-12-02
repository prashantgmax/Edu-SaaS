<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BALLOT SIDE. A candidate's place on the ballot of one contest. Generated
 * from the final candidate list (Phase 15) and never changed: ballots refer
 * to it. Public information.
 */
class BallotOption extends Model
{
    use AppendOnly;

    protected function casts(): array
    {
        return ['display_order' => 'integer'];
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
}

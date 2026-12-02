<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * VOTER SIDE — "Voter Eligibility Ledger" (SRS §11.2). One member's entry in
 * one voter list version, never changed or deleted. No relationship to ballot
 * records exists or may exist.
 */
class VoterEligibility extends Model
{
    use AppendOnly;

    protected $table = 'voter_eligibility';

    protected function casts(): array
    {
        return ['is_eligible' => 'boolean'];
    }

    public function voterListVersion(): BelongsTo
    {
        return $this->belongsTo(VoterListVersion::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function participations(): HasMany
    {
        return $this->hasMany(VoterParticipation::class);
    }
}

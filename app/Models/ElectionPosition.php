<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A contest: one position (post) in one election, with its seats (SRS §8.3).
 */
class ElectionPosition extends Model
{
    use HasFactory;

    protected $fillable = ['position_id', 'seats', 'max_selections', 'nomination_fee', 'sort_order'];

    protected function casts(): array
    {
        return [
            'seats' => 'integer',
            'max_selections' => 'integer',
            'nomination_fee' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(ElectionRule::class);
    }

    public function nominations(): HasMany
    {
        return $this->hasMany(Nomination::class);
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    public function ballotOptions(): HasMany
    {
        return $this->hasMany(BallotOption::class)->orderBy('display_order');
    }

    public function participations(): HasMany
    {
        return $this->hasMany(VoterParticipation::class);
    }

    public function seal(): HasOne
    {
        return $this->hasOne(BallotBoxSeal::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(ElectionResult::class);
    }
}

<?php

namespace App\Models;

use App\Enums\ElectionStatus;
use App\Models\Concerns\HasBilingualAttributes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * SRS §8.1 election. National level only (C-02, C-03).
 * status, published_at and geographical_scope are not mass assignable.
 */
class Election extends Model
{
    use HasBilingualAttributes, HasFactory;

    protected $fillable = [
        'code', 'name_en', 'name_hi', 'election_level_id',
        'description_en', 'description_hi', 'rules_en', 'rules_hi',
        'nomination_starts_at', 'nomination_ends_at', 'scrutiny_at', 'withdrawal_ends_at',
        'final_candidates_at', 'voting_starts_at', 'voting_ends_at', 'result_at',
        'nomination_fee', 'currency',
    ];

    protected function casts(): array
    {
        return [
            'status' => ElectionStatus::class,
            'nomination_starts_at' => 'datetime',
            'nomination_ends_at' => 'datetime',
            'scrutiny_at' => 'datetime',
            'withdrawal_ends_at' => 'datetime',
            'final_candidates_at' => 'datetime',
            'voting_starts_at' => 'datetime',
            'voting_ends_at' => 'datetime',
            'result_at' => 'datetime',
            'published_at' => 'datetime',
            'nomination_fee' => 'decimal:2',
        ];
    }

    public function electionLevel(): BelongsTo
    {
        return $this->belongsTo(ElectionLevel::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function positions(): HasMany
    {
        return $this->hasMany(ElectionPosition::class)->orderBy('sort_order');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(ElectionRule::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ElectionStatusHistory::class);
    }

    public function nominations(): HasMany
    {
        return $this->hasMany(Nomination::class);
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class);
    }

    public function voterListVersions(): HasMany
    {
        return $this->hasMany(VoterListVersion::class);
    }

    /**
     * The frozen voter list — the ONLY list voting may use (SRS §10).
     */
    public function frozenVoterList(): HasOne
    {
        return $this->hasOne(VoterListVersion::class)->where('status', VoterListVersion::STATUS_FROZEN);
    }

    public function ballotOptions(): HasMany
    {
        return $this->hasMany(BallotOption::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(ElectionResult::class);
    }

    public function officerAssignments(): HasMany
    {
        return $this->hasMany(AdminAssignment::class);
    }
}

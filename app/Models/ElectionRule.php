<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-election (or per-post) rule value: voter eligibility, candidate
 * eligibility, tie-breaking, ballot order, ... All values are business
 * decisions entered by authorized administrators.
 */
class ElectionRule extends Model
{
    protected $fillable = ['election_position_id', 'rule_key', 'value', 'notes'];

    protected $hidden = ['position_scope'];

    protected function casts(): array
    {
        return ['value' => 'json'];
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

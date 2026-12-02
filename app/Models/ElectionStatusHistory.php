<?php

namespace App\Models;

use App\Enums\ElectionStatus;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of every election lifecycle transition.
 */
class ElectionStatusHistory extends Model
{
    use AppendOnly;

    protected $table = 'election_status_history';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'from_status' => ElectionStatus::class,
            'to_status' => ElectionStatus::class,
            'changed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function election(): BelongsTo
    {
        return $this->belongsTo(Election::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}

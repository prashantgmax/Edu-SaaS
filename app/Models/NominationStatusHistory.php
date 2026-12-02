<?php

namespace App\Models;

use App\Enums\NominationStatus;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only record of every nomination status transition.
 */
class NominationStatusHistory extends Model
{
    use AppendOnly;

    protected $table = 'nomination_status_history';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'from_status' => NominationStatus::class,
            'to_status' => NominationStatus::class,
            'changed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function nomination(): BelongsTo
    {
        return $this->belongsTo(Nomination::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}

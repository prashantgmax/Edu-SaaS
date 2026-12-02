<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only log of count runs, verifications, approvals, publications and
 * tie resolutions (SRS §12). Aggregate data only — never individual ballots.
 */
class ElectionResultLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }
}

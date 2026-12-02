<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Concurrency-safe counter row, locked with SELECT ... FOR UPDATE inside the
 * transaction that consumes the next value (Phase 6/7/8/14). Formats: BD-04.
 */
class IdSequence extends Model
{
    protected function casts(): array
    {
        return ['next_value' => 'integer'];
    }
}

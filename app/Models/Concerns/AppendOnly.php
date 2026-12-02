<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Append-only records (audit logs, status histories, consent history):
 * Eloquent refuses to update or delete them.
 *
 * Model events do not cover query-builder bulk updates/deletes; Phase 26 adds
 * database-level protection (triggers / grants) and the hash chain.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (): never {
            throw new LogicException(static::class.' records are append-only and cannot be updated.');
        });

        static::deleting(function (): never {
            throw new LogicException(static::class.' records are append-only and cannot be deleted.');
        });
    }
}

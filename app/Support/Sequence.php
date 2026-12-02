<?php

namespace App\Support;

use App\Models\IdSequence;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Concurrency-safe counters (id_sequences). Must be called inside the
 * database transaction that uses the number, so a rolled-back transaction
 * also gives the number back.
 *
 * One atomic upsert takes the exclusive row lock whether or not the row
 * exists yet. (A "SELECT ... FOR UPDATE, then INSERT" deadlocks when several
 * transactions use a new key at once: each holds the same gap lock.) The
 * calling transactions also retry on deadlock.
 */
final class Sequence
{
    /** Attempts for transactions that consume a number (deadlock retry). */
    public const TRANSACTION_ATTEMPTS = 5;

    public static function next(string $key): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Sequence::next() must run inside a database transaction.');
        }

        $now = now();
        DB::statement(
            'INSERT INTO `id_sequences` (`sequence_key`, `next_value`, `created_at`, `updated_at`) VALUES (?, 2, ?, ?) '
            .'ON DUPLICATE KEY UPDATE `next_value` = `next_value` + 1, `updated_at` = ?',
            [$key, $now, $now, $now],
        );

        // We hold the exclusive lock on the row until commit.
        return IdSequence::query()->where('sequence_key', $key)->lockForUpdate()->firstOrFail()->next_value - 1;
    }
}

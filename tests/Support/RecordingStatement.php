<?php

namespace Tests\Support;

use PDO;
use PDOStatement;

/**
 * Statement class that notes every prepared statement a connection runs, and
 * the slow-query threshold at that moment (PDO::ATTR_STATEMENT_CLASS).
 */
final class RecordingStatement extends PDOStatement
{
    /** @var list<array{sql: string, long_query_time: ?string}> */
    public static array $executed = [];

    private static bool $asking = false;

    private function __construct(private readonly PDO $pdo) {}

    public function execute(?array $params = null): bool
    {
        if (! self::$asking) {
            self::$asking = true;
            $threshold = str_contains((string) $this->queryString, 'ballot_records') ? (string) $this->pdo->query('select @@session.long_query_time')->fetchColumn() : null;
            self::$asking = false;
            self::$executed[] = ['sql' => (string) $this->queryString, 'long_query_time' => $threshold];
        }

        return parent::execute($params);
    }
}

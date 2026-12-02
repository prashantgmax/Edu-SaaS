<?php

namespace App\Services\Membership;

/**
 * Result of checking an import file. Nothing is written while checking.
 */
final class MemberImportPreview
{
    /**
     * @param  list<array<string, mixed>>  $rows  valid, normalized rows
     * @param  list<string>  $errors  "Row n: …", capped for display
     */
    public function __construct(
        public readonly int $total,
        public readonly array $rows,
        public readonly array $errors,
        public readonly int $errorCount,
    ) {}

    public function isClean(): bool
    {
        return $this->errorCount === 0 && $this->rows !== [];
    }
}

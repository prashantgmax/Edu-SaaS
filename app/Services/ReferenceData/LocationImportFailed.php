<?php

namespace App\Services\ReferenceData;

use RuntimeException;

/**
 * The import file was rejected; nothing was written. $errors are ready to
 * show (translated, with line numbers), capped at the configured maximum.
 */
final class LocationImportFailed extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors, public readonly int $totalErrors)
    {
        parent::__construct('Location import rejected.');
    }

    public static function single(string $message): self
    {
        return new self([$message], 1);
    }
}

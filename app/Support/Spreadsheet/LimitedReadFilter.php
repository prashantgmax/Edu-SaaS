<?php

namespace App\Support\Spreadsheet;

use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Loads only the cells an import needs. Remembers when a cell outside the
 * limits was found, so nothing is skipped silently.
 */
final class LimitedReadFilter implements IReadFilter
{
    public bool $tooManyRows = false;

    public bool $tooManyColumns = false;

    public function __construct(private readonly int $lastRow) {}

    /**
     * @param  string  $columnAddress
     * @param  int  $row
     * @param  string  $worksheetName
     */
    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        if (strlen((string) $columnAddress) > 1) { // beyond column Z
            $this->tooManyColumns = true;

            return false;
        }

        if ((int) $row > $this->lastRow) {
            $this->tooManyRows = true;

            return false;
        }

        return true;
    }
}

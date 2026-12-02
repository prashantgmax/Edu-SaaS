<?php

namespace App\Services\ReferenceData;

/**
 * Counts of one import run (per distinct place, not per row).
 */
final class LocationImportResult
{
    /** @var array<string, int> */
    public array $created = ['state' => 0, 'district' => 0, 'pin_code' => 0];

    /** @var array<string, int> */
    public array $restored = ['state' => 0, 'district' => 0, 'pin_code' => 0];

    /** @var array<string, int> */
    public array $existing = ['state' => 0, 'district' => 0, 'pin_code' => 0];

    public int $hindiFilled = 0;

    public int $rows = 0;

    public function __construct(public readonly bool $dryRun) {}

    /**
     * @return array{rows: int, created: array<string, int>, restored: array<string, int>, existing: array<string, int>, hindi_filled: int, dry_run: bool}
     */
    public function toArray(): array
    {
        return [
            'rows' => $this->rows,
            'created' => $this->created,
            'restored' => $this->restored,
            'existing' => $this->existing,
            'hindi_filled' => $this->hindiFilled,
            'dry_run' => $this->dryRun,
        ];
    }
}

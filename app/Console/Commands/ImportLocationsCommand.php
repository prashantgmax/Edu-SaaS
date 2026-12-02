<?php

namespace App\Console\Commands;

use App\Services\ReferenceData\LocationImporter;
use App\Services\ReferenceData\LocationImportFailed;
use Illuminate\Console\Command;

/**
 * Location Master import for large files (no row limit). Same format and
 * all-or-nothing rules as the admin screen (docs/DATABASE.md, Location Master).
 */
class ImportLocationsCommand extends Command
{
    protected $signature = 'eams:import-locations
        {file : Path to a UTF-8 CSV file (state_en, state_hi, district_en, district_hi, pin_code)}
        {--dry-run : Validate and count only; write nothing}';

    protected $description = 'Import states, districts and PIN codes into the Location Master (address reference only, C-02)';

    public function handle(LocationImporter $importer): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path) || ! is_readable($path)) {
            $this->components->error(__('admin.locations.import.errors.unreadable'));

            return self::FAILURE;
        }

        try {
            $result = $importer->import($path, null, null, (bool) $this->option('dry-run'), basename($path));
        } catch (LocationImportFailed $e) {
            $this->components->error(__('admin.locations.import.rejected', ['count' => $e->totalErrors]));
            foreach ($e->errors as $error) {
                $this->line('  '.$error);
            }

            return self::FAILURE;
        }

        $summary = $result->toArray();
        $this->table(
            [__('admin.locations.level'), __('admin.locations.import.created'), __('admin.locations.import.restored'), __('admin.locations.import.existing')],
            array_map(fn (string $level) => [
                __('admin.locations.levels.'.$level),
                $summary['created'][$level],
                $summary['restored'][$level],
                $summary['existing'][$level],
            ], array_keys($summary['created'])),
        );
        $this->line(__('admin.locations.import.rows', ['count' => $summary['rows']]).' · '.__('admin.locations.import.hindi_filled', ['count' => $summary['hindi_filled']]));

        $this->components->info(__($result->dryRun ? 'admin.locations.import.checked' : 'admin.locations.import.done'));

        return self::SUCCESS;
    }
}

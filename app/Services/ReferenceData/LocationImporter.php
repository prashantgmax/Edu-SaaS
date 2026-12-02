<?php

namespace App\Services\ReferenceData;

use App\Models\Location;
use App\Models\User;
use App\Rules\SafeLabel;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Bulk import of the Location Master from a UTF-8 CSV file (C-02; the data
 * source is a business decision, BD-44).
 *
 * Format — one row per PIN code, header row required, column order free:
 *   state_en, state_hi, district_en, district_hi, pin_code
 * (state_hi / district_hi optional.)
 *
 * All-or-nothing: the whole file is validated first; any error rejects the
 * file with line numbers and nothing is written. Re-importing the same file
 * changes nothing. Existing places keep their names and active / inactive
 * status; an empty Hindi name is filled in; a deleted place is restored.
 */
final class LocationImporter
{
    /** Template / documentation order. */
    public const COLUMNS = ['state_en', 'state_hi', 'district_en', 'district_hi', 'pin_code'];

    public const REQUIRED_COLUMNS = ['state_en', 'district_en', 'pin_code'];

    private const MAX_NAME_LENGTH = 150;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  int|null  $maxRows  data-row limit (null = unlimited, console)
     *
     * @throws LocationImportFailed
     */
    public function import(string $path, ?User $actor, ?int $maxRows = null, bool $dryRun = false, string $sourceName = ''): LocationImportResult
    {
        $rows = $this->read($path, $maxRows);

        return $this->apply($rows, $actor, $dryRun, $sourceName);
    }

    /**
     * Header line for the downloadable template.
     */
    public static function templateCsv(): string
    {
        return implode(',', self::COLUMNS)."\r\n";
    }

    /**
     * Parse and validate the whole file.
     *
     * @return list<array{line: int, state_en: string, state_hi: ?string, district_en: string, district_hi: ?string, pin_code: string}>
     *
     * @throws LocationImportFailed
     */
    private function read(string $path, ?int $maxRows): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw LocationImportFailed::single(__('admin.locations.import.errors.unreadable'));
        }

        $maxErrors = max(1, (int) config('eams.location_import.max_reported_errors', 50));
        $errors = [];
        $totalErrors = 0;
        $addError = function (int $line, string $key, array $replace = []) use (&$errors, &$totalErrors, $maxErrors): void {
            $totalErrors++;
            if (count($errors) < $maxErrors) {
                $errors[] = __('admin.locations.import.errors.line', ['line' => $line, 'message' => __($key, $replace)]);
            }
        };

        try {
            $header = null;
            $rows = [];
            $line = 0;

            while (($record = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $line++;

                if ($record === [null]) {
                    continue; // blank line
                }

                foreach ($record as $field) {
                    if ($field !== null && ! mb_check_encoding($field, 'UTF-8')) {
                        throw LocationImportFailed::single(__('admin.locations.import.errors.encoding'));
                    }
                }

                if ($header === null) {
                    $record[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $record[0]);
                    $header = $this->header($record);

                    continue;
                }

                $values = array_map(fn ($v) => trim((string) $v), $record);
                if (implode('', $values) === '') {
                    continue;
                }

                if (count($values) < count($header) || array_filter(array_slice($values, count($header)), fn ($v) => $v !== '') !== []) {
                    $addError($line, 'admin.locations.import.errors.column_count', ['expected' => count($header)]);

                    continue;
                }

                if ($maxRows !== null && count($rows) >= $maxRows) {
                    throw LocationImportFailed::single(__('admin.locations.import.errors.too_many_rows', ['max' => $maxRows]));
                }

                $row = ['line' => $line];
                foreach ($header as $index => $column) {
                    $row[$column] = $values[$index];
                }

                if ($this->validateRow($row, $line, $addError)) {
                    $rows[] = [
                        'line' => $line,
                        'state_en' => $row['state_en'],
                        'state_hi' => ($row['state_hi'] ?? '') === '' ? null : $row['state_hi'],
                        'district_en' => $row['district_en'],
                        'district_hi' => ($row['district_hi'] ?? '') === '' ? null : $row['district_hi'],
                        'pin_code' => $row['pin_code'],
                    ];
                }
            }
        } finally {
            fclose($handle);
        }

        if ($header === null) {
            throw LocationImportFailed::single(__('admin.locations.import.errors.empty'));
        }

        if ($totalErrors > 0) {
            throw new LocationImportFailed($errors, $totalErrors);
        }

        if ($rows === []) {
            throw LocationImportFailed::single(__('admin.locations.import.errors.empty'));
        }

        return $rows;
    }

    /**
     * @param  list<?string>  $record
     * @return list<string>
     *
     * @throws LocationImportFailed
     */
    private function header(array $record): array
    {
        $columns = array_map(fn ($v) => mb_strtolower(trim((string) $v)), $record);

        $unknown = array_values(array_diff($columns, self::COLUMNS));
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $columns));
        $duplicates = array_keys(array_filter(array_count_values($columns), fn ($n) => $n > 1));

        // Header names come from the uploaded file: echo at most 10, each cut to 40 characters.
        $list = fn (array $names): string => implode(', ', array_map(
            fn ($name) => mb_strimwidth((string) $name, 0, 40, '…'), array_slice($names, 0, 10)));

        $problems = [];
        if ($unknown !== []) {
            $problems[] = __('admin.locations.import.errors.unknown_columns', ['columns' => $list($unknown)]);
        }
        if ($missing !== []) {
            $problems[] = __('admin.locations.import.errors.missing_columns', ['columns' => $list($missing)]);
        }
        if ($duplicates !== []) {
            $problems[] = __('admin.locations.import.errors.duplicate_columns', ['columns' => $list($duplicates)]);
        }

        if ($problems !== []) {
            throw new LocationImportFailed($problems, count($problems));
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function validateRow(array $row, int $line, callable $addError): bool
    {
        $valid = true;

        foreach (['state_en' => true, 'state_hi' => false, 'district_en' => true, 'district_hi' => false] as $column => $required) {
            $value = (string) ($row[$column] ?? '');

            if ($value === '') {
                if ($required) {
                    $addError($line, 'admin.locations.import.errors.required', ['column' => $column]);
                    $valid = false;
                }

                continue;
            }

            if (mb_strlen($value) > self::MAX_NAME_LENGTH || ! SafeLabel::passes($value)) {
                $addError($line, 'admin.locations.import.errors.invalid_name', ['column' => $column, 'max' => self::MAX_NAME_LENGTH]);
                $valid = false;
            }
        }

        if (preg_match(Location::PIN_PATTERN, (string) $row['pin_code']) !== 1) {
            $addError($line, 'admin.locations.import.errors.invalid_pin');
            $valid = false;
        }

        return $valid;
    }

    /**
     * @param  list<array{line: int, state_en: string, state_hi: ?string, district_en: string, district_hi: ?string, pin_code: string}>  $rows
     *
     * @throws LocationImportFailed
     */
    private function apply(array $rows, ?User $actor, bool $dryRun, string $sourceName): LocationImportResult
    {
        $result = new LocationImportResult($dryRun);
        $result->rows = count($rows);

        /** @var array<string, Location> $states */
        $states = [];
        foreach (Location::withTrashed()->where('level', Location::LEVEL_STATE)->get() as $state) {
            $states[self::key($state->name_en)] = $state;
        }
        /** @var array<int, array<string, Location>> $districts keyed by state id */
        $districts = [];
        /** @var array<int, array<string, Location>> $pins keyed by district id */
        $pins = [];
        /** @var array<string, true> $seen places already counted */
        $seen = [];

        DB::beginTransaction();

        try {
            foreach ($rows as $row) {
                $state = $this->resolve($states, self::key($row['state_en']), Location::LEVEL_STATE, null,
                    ['name_en' => $row['state_en'], 'name_hi' => $row['state_hi'], 'code' => null], $result, $seen);

                $districts[$state->id] ??= $this->children($state, Location::LEVEL_DISTRICT, fn (Location $d) => self::key($d->name_en));
                $district = $this->resolve($districts[$state->id], self::key($row['district_en']), Location::LEVEL_DISTRICT, $state,
                    ['name_en' => $row['district_en'], 'name_hi' => $row['district_hi'], 'code' => null], $result, $seen);

                $pins[$district->id] ??= $this->children($district, Location::LEVEL_PIN_CODE, fn (Location $p) => (string) $p->code);
                $this->resolve($pins[$district->id], $row['pin_code'], Location::LEVEL_PIN_CODE, $district,
                    ['name_en' => $row['pin_code'], 'name_hi' => null, 'code' => $row['pin_code']], $result, $seen);
            }

            if (! $dryRun) {
                $this->audit->record('locations', 'locations.imported', null,
                    new: ['source' => mb_substr($sourceName, 0, 150)] + $result->toArray(), actor: $actor);
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (UniqueConstraintViolationException) {
            DB::rollBack();

            throw LocationImportFailed::single(__('admin.locations.import.errors.conflict'));
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $result;
    }

    /**
     * @param  array<string, Location>  $siblings  (by reference: new rows are added)
     * @param  array{name_en: string, name_hi: ?string, code: ?string}  $attributes
     * @param  array<string, true>  $seen
     */
    private function resolve(array &$siblings, string $key, string $level, ?Location $parent, array $attributes, LocationImportResult $result, array &$seen): Location
    {
        $seenKey = $level.':'.($parent?->id ?? 0).':'.$key;
        $location = $siblings[$key] ?? null;

        if ($location === null) {
            $location = (new Location)->forceFill($attributes + [
                'parent_id' => $parent?->id,
                'level' => $level,
                'is_active' => true,
            ]);
            $location->save();
            $siblings[$key] = $location;
            $result->created[$level]++;
            $seen[$seenKey] = true;

            return $location;
        }

        if ($location->trashed()) {
            $location->forceFill(['is_active' => true]);
            $location->restore();
            $result->restored[$level]++;
            $seen[$seenKey] = true;
        } elseif (! isset($seen[$seenKey])) {
            $result->existing[$level]++;
            $seen[$seenKey] = true;
        }

        if ($attributes['name_hi'] !== null && ($location->name_hi === null || $location->name_hi === '')) {
            $location->forceFill(['name_hi' => $attributes['name_hi']])->save();
            $result->hindiFilled++;
        }

        return $location;
    }

    /**
     * @param  callable(Location): string  $keyOf
     * @return array<string, Location>
     */
    private function children(Location $parent, string $level, callable $keyOf): array
    {
        if (! $parent->exists || $parent->wasRecentlyCreated) {
            return [];
        }

        $map = [];
        foreach (Location::withTrashed()->where('level', $level)->where('parent_id', $parent->id)->get() as $child) {
            $map[$keyOf($child)] = $child;
        }

        return $map;
    }

    private static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}

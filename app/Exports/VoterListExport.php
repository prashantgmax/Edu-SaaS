<?php

namespace App\Exports;

use App\Models\VoterEligibility;
use App\Models\VoterListVersion;
use App\Support\SpreadsheetSafe;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * One voter list version as Excel / CSV: membership number, name and the
 * result — no contact or profile data (BD-21). Every cell is text and passed
 * through SpreadsheetSafe.
 */
class VoterListExport extends StringValueBinder implements FromQuery, WithCustomCsvSettings, WithCustomValueBinder, WithHeadings, WithMapping
{
    use Exportable;

    public const SCOPES = ['eligible', 'excluded', 'all'];

    public function __construct(private readonly VoterListVersion $version, private readonly string $scope, private readonly string $locale) {}

    /**
     * @return Builder<VoterEligibility>
     */
    public function query(): Builder
    {
        return VoterEligibility::query()->where('voter_list_version_id', $this->version->getKey())
            ->when($this->scope !== 'all', fn (Builder $entries) => $entries->where('is_eligible', $this->scope === 'eligible'))
            ->orderBy('snapshot_membership_id')->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function getCsvSettings(): array
    {
        return ['use_bom' => true]; // Excel needs it to show Hindi
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_map(fn (string $column): string => __('voters.export.columns.'.$column, [], $this->locale),
            $this->scope === 'eligible' ? ['membership_id', 'name'] : ['membership_id', 'name', 'result', 'reason']);
    }

    /**
     * @param  VoterEligibility  $entry
     * @return list<string>
     */
    public function map($entry): array
    {
        $row = [$entry->snapshot_membership_id, $entry->snapshot_member_name];
        if ($this->scope !== 'eligible') {
            $row[] = __($entry->is_eligible ? 'voters.eligible' : 'voters.excluded', [], $this->locale);
            $row[] = $entry->exclusion_reason === null ? '' : __('voters.reasons.'.$entry->exclusion_reason, [], $this->locale);
        }

        return array_map(SpreadsheetSafe::text(...), $row);
    }
}

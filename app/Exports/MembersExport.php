<?php

namespace App\Exports;

use App\Models\Member;
use App\Models\User;
use App\Support\Members\MemberDirectory;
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
 * Member list as Excel / CSV. Every cell is written as text (never a
 * formula) and passed through SpreadsheetSafe. Rows are limited to what the
 * requesting administrator may see.
 */
class MembersExport extends StringValueBinder implements FromQuery, WithCustomCsvSettings, WithCustomValueBinder, WithHeadings, WithMapping
{
    use Exportable;

    public const COLUMNS = ['membership_id', 'registration_reference', 'full_name', 'mobile', 'email', 'institution_name', 'designation', 'status', 'valid_until'];

    /**
     * @param  array{q?: ?string, status?: ?string}  $filters
     */
    public function __construct(private readonly User $user, private readonly array $filters, private readonly string $locale) {}

    /**
     * @return Builder<Member>
     */
    public function query(): Builder
    {
        return MemberDirectory::search($this->user, $this->filters)->with(['user', 'designation', 'memberships'])->orderBy('id');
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
        return array_map(fn (string $column) => __('members.export.columns.'.$column, [], $this->locale), self::COLUMNS);
    }

    /**
     * @param  Member  $member
     * @return list<string>
     */
    public function map($member): array
    {
        $period = $member->memberships->sortByDesc('id')->first();
        $designation = $member->designation?->code === 'other' && filled($member->designation_other)
            ? $member->designation_other : $member->designation?->localized('name', $this->locale);

        return array_map(SpreadsheetSafe::text(...), [
            $member->membership_id, $member->registration_reference, $member->full_name,
            $member->user?->mobile, $member->user?->email, $member->institution_name, $designation,
            __('enums.membership_status.'.$member->status->value, [], $this->locale),
            $period?->expires_on?->format((string) config('eams.formats.date', 'd-m-Y')),
        ]);
    }
}

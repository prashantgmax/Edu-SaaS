<?php

namespace App\Exports;

use App\Models\MasterOption;
use App\Models\MembershipPlan;
use App\Services\Membership\MemberImporter;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Empty import template: the header row, plus a second sheet listing the codes
 * that can be used for the master columns and plan_code.
 */
class MemberImportTemplate implements WithMultipleSheets
{
    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        $codes = [['column', 'code', 'english', 'hindi']];
        foreach (MasterOption::query()->where('is_active', true)->orderBy('type')->orderBy('sort_order')->get() as $option) {
            $codes[] = [$option->type, $option->code, $option->name_en, $option->name_hi];
        }
        foreach (MembershipPlan::query()->selectable()->get() as $plan) {
            $codes[] = ['plan_code', $plan->code, $plan->name_en, $plan->name_hi];
        }

        return [$this->sheet('members', [MemberImporter::COLUMNS]), $this->sheet('codes', $codes)];
    }

    /**
     * @param  list<list<?string>>  $rows
     */
    private function sheet(string $title, array $rows): object
    {
        return new class($title, $rows) implements FromArray, WithTitle
        {
            /**
             * @param  list<list<?string>>  $rows
             */
            public function __construct(private readonly string $name, private readonly array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }

            public function title(): string
            {
                return $this->name;
            }
        };
    }
}

<?php

namespace Database\Seeders;

use App\Models\MasterOption;
use Illuminate\Database\Seeder;

/**
 * TODO(BD-41): PLACEHOLDER dropdown values for the SRS §4.1 masters.
 *
 * The real values are a business decision of the organization. Every row
 * seeded here is flagged is_placeholder = true so administrators can see
 * which values still need confirmation; they edit / replace them in the
 * Masters screen (Phase 5). Existing rows are never overwritten.
 */
class MasterOptionPlaceholderSeeder extends Seeder
{
    public const PLACEHOLDERS = [
        MasterOption::TYPE_GENDER => [
            ['male', 'Male', 'पुरुष'],
            ['female', 'Female', 'महिला'],
            ['other', 'Other', 'अन्य'],
        ],
        MasterOption::TYPE_EDUCATION_QUALIFICATION => [
            ['graduate', 'Graduate', 'स्नातक'],
            ['postgraduate', 'Postgraduate', 'स्नातकोत्तर'],
            ['other', 'Other', 'अन्य'],
        ],
        MasterOption::TYPE_PROFESSION => [
            ['teacher', 'Teacher', 'शिक्षक'],
            ['other', 'Other', 'अन्य'],
        ],
        MasterOption::TYPE_DESIGNATION => [
            ['other', 'Other', 'अन्य'],
        ],
    ];

    public function run(): void
    {
        foreach (self::PLACEHOLDERS as $type => $options) {
            foreach ($options as $index => [$code, $nameEn, $nameHi]) {
                $option = MasterOption::withTrashed()->firstOrNew(['type' => $type, 'code' => $code]);

                if (! $option->exists) {
                    $option->forceFill([
                        'name_en' => $nameEn,
                        'name_hi' => $nameHi,
                        'sort_order' => $index + 1,
                        'is_active' => true,
                        'is_placeholder' => true,
                    ])->save();
                }
            }
        }
    }
}

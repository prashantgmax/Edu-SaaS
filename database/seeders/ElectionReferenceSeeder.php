<?php

namespace Database\Seeders;

use App\Models\ElectionLevel;
use App\Models\Position;
use Illuminate\Database\Seeder;

/**
 * SRS §8.2 / §8.3: the only election level is National (C-03), and the
 * position master starts with the three SRS positions (C-25).
 * Creates missing rows only; never overwrites administrator edits.
 */
class ElectionReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $national = ElectionLevel::query()->firstOrCreate(
            ['code' => ElectionLevel::NATIONAL],
            ['name_en' => 'National', 'name_hi' => 'राष्ट्रीय', 'is_active' => true, 'sort_order' => 1],
        );

        $positions = [
            [Position::NATIONAL_PRESIDENT, 'National President', 'राष्ट्रीय अध्यक्ष', 1],
            [Position::VICE_PRESIDENT, 'Vice President', 'उपाध्यक्ष', 2],
            [Position::GENERAL_SECRETARY, 'General Secretary', 'महासचिव', 3],
        ];

        foreach ($positions as [$code, $nameEn, $nameHi, $order]) {
            Position::query()->firstOrCreate(
                ['code' => $code],
                [
                    'election_level_id' => $national->getKey(),
                    'name_en' => $nameEn,
                    'name_hi' => $nameHi,
                    'sort_order' => $order,
                    'is_active' => true,
                ],
            );
        }
    }
}

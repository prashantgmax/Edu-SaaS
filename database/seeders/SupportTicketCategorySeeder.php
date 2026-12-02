<?php

namespace Database\Seeders;

use App\Models\SupportTicketCategory;
use Illuminate\Database\Seeder;

/**
 * SRS §17 — exactly these six categories, in this order.
 */
class SupportTicketCategorySeeder extends Seeder
{
    public const CATEGORIES = [
        ['registration', 'Registration', 'पंजीकरण'],
        ['membership', 'Membership', 'सदस्यता'],
        ['payment', 'Payment', 'भुगतान'],
        ['nomination', 'Nomination', 'नामांकन'],
        ['voting', 'Voting', 'मतदान'],
        ['other', 'Other', 'अन्य'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $index => [$code, $nameEn, $nameHi]) {
            SupportTicketCategory::query()->firstOrCreate(
                ['code' => $code],
                ['name_en' => $nameEn, 'name_hi' => $nameHi, 'sort_order' => $index + 1, 'is_active' => true],
            );
        }
    }
}

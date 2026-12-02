<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Reference data required by every environment. Safe to re-run: seeders only
 * create missing rows and never overwrite administrator changes.
 * No test users, no demo data, no hardcoded passwords.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            ElectionReferenceSeeder::class,
            SupportTicketCategorySeeder::class,
            MasterOptionPlaceholderSeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}

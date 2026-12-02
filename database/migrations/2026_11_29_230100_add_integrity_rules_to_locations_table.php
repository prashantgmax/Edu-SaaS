<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 — Location Master integrity enforced by MySQL (address reference
 * only, C-02):
 *
 *  - level is one of state | district | pin_code;
 *  - a state has no parent; a district and a PIN code always have one;
 *  - a PIN code row carries a 6-digit Indian PIN (first digit 1–9);
 *  - a state / district name is unique within its parent, case-insensitive
 *    (generated key + unique index; the existing unique on
 *    (level, parent_id, code) already covers PIN codes per district).
 *
 * Soft-deleted rows keep their key, so re-adding a removed place restores
 * the old row instead of creating a duplicate (LocationService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('name_key', 200)->nullable()->after('name_hi')
                ->storedAs("CASE WHEN `level` IN ('state', 'district') THEN CONCAT(`level`, ':', COALESCE(`parent_id`, 0), ':', `name_en`) ELSE NULL END");
            $table->unique('name_key', 'locations_unique_name_per_parent');
        });

        DB::statement("ALTER TABLE `locations` ADD CONSTRAINT `locations_level_valid` CHECK (`level` IN ('state', 'district', 'pin_code'))");
        DB::statement("ALTER TABLE `locations` ADD CONSTRAINT `locations_parent_matches_level` CHECK ((`level` = 'state' AND `parent_id` IS NULL) OR (`level` <> 'state' AND `parent_id` IS NOT NULL))");
        DB::statement("ALTER TABLE `locations` ADD CONSTRAINT `locations_pin_code_format` CHECK (`level` <> 'pin_code' OR (`code` IS NOT NULL AND REGEXP_LIKE(`code`, '^[1-9][0-9]{5}$')))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `locations` DROP CHECK `locations_pin_code_format`');
        DB::statement('ALTER TABLE `locations` DROP CHECK `locations_parent_matches_level`');
        DB::statement('ALTER TABLE `locations` DROP CHECK `locations_level_valid`');

        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique('locations_unique_name_per_parent');
            $table->dropColumn('name_key');
        });
    }
};

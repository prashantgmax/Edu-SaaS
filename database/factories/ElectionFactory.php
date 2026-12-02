<?php

namespace Database\Factories;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Models\ElectionLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only — real schedules and rules are configured per election.
 *
 * @extends Factory<Election>
 */
class ElectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'TEST-'.fake()->unique()->numerify('####'),
            'name_en' => 'Test National Election',
            'name_hi' => 'परीक्षण राष्ट्रीय चुनाव',
            'election_level_id' => fn () => ElectionLevel::query()->firstOrCreate(
                ['code' => ElectionLevel::NATIONAL],
                ['name_en' => 'National', 'name_hi' => 'राष्ट्रीय', 'is_active' => true, 'sort_order' => 1],
            )->getKey(),
            'geographical_scope' => 'national',
            'status' => ElectionStatus::Draft,
            'currency' => 'INR',
        ];
    }
}

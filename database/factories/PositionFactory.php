<?php

namespace Database\Factories;

use App\Models\ElectionLevel;
use App\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Position>
 */
class PositionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'election_level_id' => fn () => ElectionLevel::query()->firstOrCreate(
                ['code' => ElectionLevel::NATIONAL],
                ['name_en' => 'National', 'name_hi' => 'राष्ट्रीय', 'is_active' => true, 'sort_order' => 1],
            )->getKey(),
            'code' => 'test_position_'.fake()->unique()->lexify('??????'),
            'name_en' => 'Test Position',
            'name_hi' => 'परीक्षण पद',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}

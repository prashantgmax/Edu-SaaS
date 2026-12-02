<?php

namespace Database\Factories;

use App\Models\MasterOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only — real dropdown values are a business decision (BD-41).
 *
 * @extends Factory<MasterOption>
 */
class MasterOptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => MasterOption::TYPE_PROFESSION,
            'code' => 'test_'.fake()->unique()->lexify('??????'),
            'name_en' => 'Test value',
            'name_hi' => 'परीक्षण मान',
            'sort_order' => 0,
            'is_active' => true,
            'is_placeholder' => false,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}

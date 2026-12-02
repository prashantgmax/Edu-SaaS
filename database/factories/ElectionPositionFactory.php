<?php

namespace Database\Factories;

use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ElectionPosition>
 */
class ElectionPositionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'election_id' => Election::factory(),
            'position_id' => Position::factory(),
            'seats' => 1,
            'max_selections' => 1,
            'sort_order' => 0,
        ];
    }
}

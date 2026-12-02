<?php

namespace Database\Factories;

use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only — the real Location Master source is a business decision (BD-44).
 *
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'parent_id' => null,
            'level' => Location::LEVEL_STATE,
            'code' => null,
            'name_en' => 'Test State '.fake()->unique()->numerify('####'),
            'name_hi' => null,
            'is_active' => true,
        ];
    }

    public function district(?Location $state = null): static
    {
        return $this->state(fn () => [
            'parent_id' => $state?->id ?? Location::factory(),
            'level' => Location::LEVEL_DISTRICT,
            'name_en' => 'Test District '.fake()->unique()->numerify('####'),
        ]);
    }

    public function pinCode(?Location $district = null, ?string $pin = null): static
    {
        return $this->state(function () use ($district, $pin) {
            $code = $pin ?? fake()->unique()->numerify('9#####');

            return [
                'parent_id' => $district?->id ?? Location::factory()->district(),
                'level' => Location::LEVEL_PIN_CODE,
                'code' => $code,
                'name_en' => $code,
            ];
        });
    }
}

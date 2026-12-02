<?php

namespace Database\Factories;

use App\Enums\NominationStatus;
use App\Models\ElectionPosition;
use App\Models\Member;
use App\Models\Nomination;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Nomination>
 */
class NominationFactory extends Factory
{
    public function definition(): array
    {
        // Order matters: election_id is derived from the resolved election_position_id.
        return [
            'election_position_id' => ElectionPosition::factory(),
            'election_id' => fn (array $attributes) => ElectionPosition::query()
                ->findOrFail($attributes['election_position_id'])->election_id,
            'member_id' => Member::factory()->approved(),
            'nomination_id' => 'TEST-NOM-'.fake()->unique()->numerify('######'),
            'manifesto' => '<p>Test manifesto</p>',
            'candidate_introduction' => 'Test introduction',
            'currency' => 'INR',
            'status' => NominationStatus::Submitted,
            'submitted_at' => now(),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => NominationStatus::Approved, 'decided_at' => now()]);
    }
}

<?php

namespace Database\Factories;

use App\Models\Candidate;
use App\Models\Nomination;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Candidate>
 */
class CandidateFactory extends Factory
{
    public function definition(): array
    {
        // Election, post and member are taken from the (approved) nomination.
        return [
            'nomination_id' => Nomination::factory()->approved(),
            'election_id' => fn (array $a) => Nomination::query()->findOrFail($a['nomination_id'])->election_id,
            'election_position_id' => fn (array $a) => Nomination::query()->findOrFail($a['nomination_id'])->election_position_id,
            'member_id' => fn (array $a) => Nomination::query()->findOrFail($a['nomination_id'])->member_id,
            'status' => Candidate::STATUS_APPROVED,
        ];
    }
}

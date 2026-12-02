<?php

namespace Database\Factories;

use App\Enums\MembershipStatus;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->withMobile(),
            'full_name' => fake()->name(),
            'father_or_husband_name' => fake()->name('male'),
            'date_of_birth' => fake()->dateTimeBetween('-60 years', '-25 years')->format('Y-m-d'),
            'institution_name' => fake()->company(),
            'experience_years' => fake()->numberBetween(0, 35),
            'status' => MembershipStatus::Draft,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => MembershipStatus::Approved,
            'registration_reference' => 'TEST-REG-'.fake()->unique()->numerify('######'),
            'membership_id' => 'TEST-MEM-'.fake()->unique()->numerify('######'),
            'submitted_at' => now()->subDays(10),
            'approved_at' => now()->subDays(5),
        ]);
    }
}

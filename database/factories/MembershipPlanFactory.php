<?php

namespace Database\Factories;

use App\Models\MembershipPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only — real plans and fees are configured by an administrator (BD-03).
 *
 * @extends Factory<MembershipPlan>
 */
class MembershipPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'plan_'.fake()->unique()->lexify('????????'),
            'name_en' => 'Test Plan',
            'name_hi' => 'परीक्षण योजना',
            'registration_fee' => '100.00',
            'renewal_fee' => '50.00',
            'currency' => 'INR',
            'validity_months' => 12,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function free(): static
    {
        return $this->state(fn () => ['registration_fee' => '0.00', 'renewal_fee' => '0.00']);
    }
}

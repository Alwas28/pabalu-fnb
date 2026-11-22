<?php

namespace Database\Factories;

use App\Enums\BusinessType;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'business_type' => BusinessType::Fnb,
            'code' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'tagline' => fake()->sentence(),
            'price_monthly' => 50000,
            'price_yearly' => 500000,
            'custom_pricing' => false,
            'max_outlets' => 1,
            'max_users' => 2,
            'features' => [],
            'is_default' => false,
            'is_featured' => false,
            'is_active' => true,
            'sort_order' => 100,
        ];
    }
}

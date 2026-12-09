<?php

namespace Database\Factories;

use App\Models\ContestCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContestCategory>
 */
class ContestCategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'type' => fake()->randomElement(['individual', 'group', 'school_paper']),
            'has_levels' => true,
            'level_allowed' => 'both',
            'is_active' => true,
        ];
    }
}

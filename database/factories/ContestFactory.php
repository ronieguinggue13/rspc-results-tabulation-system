<?php

namespace Database\Factories;

use App\Models\ContestCategory;
use App\Models\Contest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contest>
 */
class ContestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => ContestCategory::factory(),
            'level' => fake()->randomElement(['Elementary', 'Secondary']),
            'language' => fake()->randomElement(['English', 'Filipino']),
            'status' => 'draft',
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Contestant;
use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeamMember>
 */
class TeamMemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contestant_id' => Contestant::factory(),
            'name' => fake()->name(),
            'role' => 'Team member',
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\Contestant;
use App\Models\PhaseCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhaseCode>
 */
class PhaseCodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contestant_id' => fn () => Contestant::factory()->create()->id,
            'contest_id' => fn (array $attributes) => Contestant::query()
                ->findOrFail($attributes['contestant_id'])
                ->contest_id,
            'phase' => 1,
            'suffix' => random_int(1, 60),
            'code' => fn (array $attributes): string => sprintf(
                'P%d-E%04d-%04d',
                $attributes['phase'],
                $attributes['contest_id'],
                $attributes['suffix']
            ),
        ];
    }
}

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
            'code' => function (array $attributes): string {
                $contestant = Contestant::query()->findOrFail($attributes['contestant_id']);
                $registrationId = (string) $contestant->registration_id;
                $letterCode = str_contains($registrationId, '-')
                    ? substr($registrationId, 0, (int) strpos($registrationId, '-'))
                    : 'RSPC';

                return sprintf(
                    'P%d-%s-%04d',
                    $attributes['phase'],
                    strtoupper($letterCode),
                    $attributes['suffix']
                );
            },
        ];
    }
}

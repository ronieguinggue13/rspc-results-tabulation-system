<?php

namespace Database\Factories;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'action' => 'updated',
            'model' => 'App\\Models\\Contest',
            'model_id' => (string) fake()->numberBetween(1, 1000),
            'old' => null,
            'new' => null,
            'ip' => fake()->ipv4(),
        ];
    }
}

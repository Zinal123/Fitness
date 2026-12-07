<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\BodyMeasurement>
 */
class BodyMeasurementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => User::factory(),
            'measured_on' => fake()->unique()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'weight_kg' => fake()->randomFloat(1, 55, 95),
            'waist_cm' => fake()->randomFloat(1, 65, 105),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\GymClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ClassSession>
 */
class ClassSessionFactory extends Factory
{
    public function definition(): array
    {
        $start = now()->addDays(2)->setTime(7, 0);

        return [
            'gym_class_id' => GymClass::factory(),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addHour(),
            'capacity' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ClassBooking>
 */
class ClassBookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'class_session_id' => ClassSession::factory(),
            'customer_id' => User::factory(),
            'status' => ClassBooking::BOOKED,
            'queued_at' => now(),
        ];
    }
}

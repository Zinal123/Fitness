<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A few sample classes with two weeks of sessions, for trying out booking locally. Development only.
 */
class GymClassSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || GymClass::exists()) {
            return;
        }

        $trainer = User::role(RoleName::Trainer->value)->first();

        // name, weekdays (1 = Monday), start time, minutes, places
        $classes = [
            ['Morning Yoga', [1, 3, 5], '06:30', 60, 12],
            ['HIIT Circuit', [2, 4], '18:00', 45, 10],
            ['Zumba', [6], '10:00', 60, 20],
        ];

        foreach ($classes as [$name, $weekdays, $time, $minutes, $places]) {
            $class = GymClass::create([
                'name' => $name, 'trainer_id' => $trainer?->id, 'capacity' => $places,
                'duration_minutes' => $minutes, 'is_active' => true,
                'description' => "{$name}: all levels welcome.",
            ]);

            for ($day = 1; $day <= 14; $day++) {
                $date = now()->addDays($day);

                if (! in_array($date->dayOfWeekIso, $weekdays, true)) {
                    continue;
                }

                $start = $date->copy()->setTimeFromTimeString($time);
                ClassSession::create(['gym_class_id' => $class->id, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($minutes)]);
            }
        }
    }
}

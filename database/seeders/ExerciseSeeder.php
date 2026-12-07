<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Exercise;
use App\Models\FitnessProfile;
use App\Models\ScheduledExercise;
use App\Models\User;
use Illuminate\Database\Seeder;

class ExerciseSeeder extends Seeder
{
    public function run(): void
    {
        // name => [muscle group, equipment, intensity, difficulty, goals, avoid for]
        $library = [
            'Barbell Bench Press' => ['chest', 'Barbell, bench', 'moderate', 'intermediate', ['muscle_gain', 'strength'], ['shoulder', 'wrist']],
            'Incline Dumbbell Press' => ['chest', 'Dumbbells, incline bench', 'moderate', 'intermediate', ['muscle_gain', 'strength'], ['shoulder']],
            'Push-ups' => ['chest', 'Bodyweight', 'moderate', 'beginner', ['muscle_gain', 'endurance', 'general'], ['wrist', 'shoulder']],
            'Pull-ups' => ['back', 'Pull-up bar', 'high', 'intermediate', ['strength', 'muscle_gain'], ['shoulder']],
            'Lat Pulldown' => ['back', 'Cable machine', 'moderate', 'beginner', ['muscle_gain', 'strength', 'general'], ['shoulder']],
            'Barbell Row' => ['back', 'Barbell', 'moderate', 'intermediate', ['muscle_gain', 'strength'], ['lower_back']],
            'Seated Cable Row' => ['back', 'Cable machine', 'low', 'beginner', ['muscle_gain', 'general'], []],
            'Overhead Press' => ['shoulders', 'Barbell', 'moderate', 'intermediate', ['strength', 'muscle_gain'], ['shoulder', 'neck']],
            'Lateral Raise' => ['shoulders', 'Dumbbells', 'low', 'beginner', ['muscle_gain'], ['shoulder']],
            'Bicep Curl' => ['arms', 'Dumbbells', 'low', 'beginner', ['muscle_gain', 'general'], ['wrist']],
            'Triceps Dips' => ['arms', 'Parallel bars', 'moderate', 'intermediate', ['muscle_gain', 'strength'], ['shoulder', 'wrist']],
            'Back Squat' => ['legs', 'Barbell, rack', 'high', 'intermediate', ['strength', 'muscle_gain'], ['knee', 'lower_back']],
            'Goblet Squat' => ['legs', 'Dumbbell', 'moderate', 'beginner', ['muscle_gain', 'fat_loss', 'general', 'strength'], ['knee']],
            'Leg Press' => ['legs', 'Leg press machine', 'moderate', 'beginner', ['muscle_gain', 'strength'], ['knee']],
            'Romanian Deadlift' => ['legs', 'Barbell', 'moderate', 'intermediate', ['strength', 'muscle_gain'], ['lower_back']],
            'Walking Lunges' => ['legs', 'Dumbbells', 'moderate', 'beginner', ['fat_loss', 'muscle_gain', 'general'], ['knee', 'ankle']],
            'Hip Thrust' => ['glutes', 'Barbell, bench', 'moderate', 'beginner', ['muscle_gain', 'strength'], []],
            'Glute Bridge' => ['glutes', 'Mat', 'low', 'beginner', ['muscle_gain', 'general', 'strength'], []],
            'Plank' => ['core', 'Bodyweight', 'low', 'beginner', ['general', 'strength', 'endurance'], ['shoulder', 'pregnancy']],
            'Bird Dog' => ['core', 'Mat', 'low', 'beginner', ['general', 'strength', 'flexibility'], ['wrist']],
            'Hanging Leg Raise' => ['core', 'Pull-up bar', 'high', 'intermediate', ['strength'], ['shoulder', 'lower_back', 'pregnancy']],
            'Brisk Walk' => ['cardio', 'Treadmill or outdoors', 'low', 'beginner', ['fat_loss', 'endurance', 'general'], []],
            'Stationary Bike' => ['cardio', 'Exercise bike', 'moderate', 'beginner', ['fat_loss', 'endurance', 'general'], []],
            'Rowing Machine' => ['cardio', 'Rower', 'moderate', 'beginner', ['fat_loss', 'endurance', 'general'], ['lower_back']],
            'Treadmill Run' => ['cardio', 'Treadmill', 'high', 'beginner', ['fat_loss', 'endurance'], ['knee', 'ankle', 'heart_bp']],
            'Jump Rope' => ['cardio', 'Skipping rope', 'high', 'intermediate', ['fat_loss', 'endurance'], ['knee', 'ankle', 'heart_bp', 'pregnancy']],
            'Burpees' => ['full_body', 'Bodyweight', 'high', 'intermediate', ['fat_loss', 'endurance'], ['knee', 'wrist', 'heart_bp', 'pregnancy']],
            'Yoga Flow' => ['mobility', 'Mat', 'low', 'beginner', ['flexibility', 'general'], ['wrist']],
            'Cat-Cow Stretch' => ['mobility', 'Mat', 'low', 'beginner', ['flexibility', 'general'], []],
            'Hamstring Stretch' => ['mobility', 'Mat', 'low', 'beginner', ['flexibility', 'general'], []],
        ];

        foreach ($library as $name => [$group, $equipment, $intensity, $difficulty, $goals, $avoid]) {
            $exercise = Exercise::firstOrCreate(['name' => $name], [
                'muscle_group' => $group,
                'equipment' => $equipment,
                'intensity' => $intensity,
                'difficulty' => $difficulty,
                'goals' => $goals,
                'avoid_for' => $avoid,
                'is_active' => true,
            ]);

            // Exercises created before the suitability tags existed get them once.
            // Anything a trainer has already tagged is left alone.
            if (! $exercise->wasRecentlyCreated && $exercise->goals === null) {
                $exercise->update(['intensity' => $intensity, 'difficulty' => $difficulty, 'goals' => $goals, 'avoid_for' => $avoid]);
            }
        }

        $this->seedDemoSchedule();
        $this->seedDemoProfile();
    }

    /** A sample week for the demo customer, so the portal is not empty on first run. */
    private function seedDemoSchedule(): void
    {
        $customer = User::where('email', 'customer@gym.test')->first();
        $trainer = User::where('email', 'trainer@gym.test')->first();

        if (! $customer || ! $trainer || ! $customer->hasRole(RoleName::Customer->value) || $customer->scheduledExercises()->exists()) {
            return;
        }

        // day (ISO) => [exercise, sets, reps, duration minutes]
        $week = [
            1 => [['Barbell Bench Press', 4, 8, null], ['Incline Dumbbell Press', 3, 10, null], ['Triceps Dips', 3, 12, null]],
            2 => [['Back Squat', 4, 8, null], ['Romanian Deadlift', 3, 10, null], ['Plank', 3, null, 1]],
            3 => [['Treadmill Run', 1, null, 30], ['Hamstring Stretch', 2, null, 5]],
            4 => [['Pull-ups', 4, 6, null], ['Barbell Row', 3, 10, null], ['Bicep Curl', 3, 12, null]],
            5 => [['Overhead Press', 4, 8, null], ['Lateral Raise', 3, 15, null], ['Hanging Leg Raise', 3, 12, null]],
            6 => [['Burpees', 4, 15, null], ['Rowing Machine', 1, null, 20]],
        ];

        foreach ($week as $day => $items) {
            foreach ($items as $order => [$name, $sets, $reps, $minutes]) {
                ScheduledExercise::create([
                    'customer_id' => $customer->id,
                    'trainer_id' => $trainer->id,
                    'exercise_id' => Exercise::where('name', $name)->value('id'),
                    'day_of_week' => $day,
                    'sort_order' => $order + 1,
                    'sets' => $sets,
                    'reps' => $reps,
                    'duration_minutes' => $minutes,
                    'rest_seconds' => $reps ? 90 : null,
                ]);
            }
        }
        // Sunday (7) is intentionally a rest day.
    }

    /** A profile for the demo customer, with cycle tracking on, so the suggestions page has something to show. */
    private function seedDemoProfile(): void
    {
        $customer = User::where('email', 'customer@gym.test')->first();

        if (! $customer || $customer->fitnessProfile()->exists()) {
            return;
        }

        $customer->update(['gender' => $customer->gender ?? 'female']);

        $customer->fitnessProfile()->create([
            'goal' => 'fat_loss',
            'experience' => 'beginner',
            'height_cm' => 165,
            'weight_kg' => 68.0,
            'target_weight_kg' => 62.0,
            'days_per_week' => 4,
            'limitations' => ['knee'],
            'notes' => 'Demo profile: prefers morning sessions.',
            'tracks_cycle' => true,
            'cycle_length_days' => FitnessProfile::CYCLE_DEFAULT_LENGTH,
            'period_length_days' => FitnessProfile::CYCLE_DEFAULT_PERIOD,
            'last_period_start' => now()->subDays(17)->toDateString(),
        ]);
    }
}

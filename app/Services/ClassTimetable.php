<?php

namespace App\Services;

use App\Exceptions\ClassBookingException;
use App\Models\ClassSession;
use App\Models\GymClass;
use Illuminate\Support\Carbon;

/**
 * Puts dated sessions of a class on the timetable. Used by the admin class screen and by trainers for the classes they teach.
 */
class ClassTimetable
{
    /**
     * Adds one session, or the same weekday and time for several weeks. A session that already exists is left alone.
     *
     * @return array{created: int, skipped: int}
     *
     * @throws ClassBookingException
     */
    public function addSessions(GymClass $class, string $date, string $time, int $weeks): array
    {
        if (! $class->is_active) {
            throw new ClassBookingException("{$class->name} is inactive. Make it active before adding sessions.");
        }

        $first = Carbon::parse($date.' '.$time, config('app.timezone'));

        if ($first->lte(now())) {
            throw new ClassBookingException('The first session must start in the future.');
        }

        $created = 0;

        for ($week = 0; $week < $weeks; $week++) {
            $start = $first->copy()->addWeeks($week);

            $session = ClassSession::firstOrCreate(
                ['gym_class_id' => $class->id, 'starts_at' => $start],
                ['ends_at' => $start->copy()->addMinutes($class->duration_minutes)],
            );

            $created += $session->wasRecentlyCreated ? 1 : 0;
        }

        return ['created' => $created, 'skipped' => $weeks - $created];
    }
}

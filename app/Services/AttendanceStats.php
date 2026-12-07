<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Visit counts and the "days in a row" streak for one customer.
 */
class AttendanceStats
{
    /**
     * Consecutive days with at least one visit, ending today. A streak is still alive if the
     * last visit was yesterday (they can still come today), but not if it was earlier.
     *
     * @param  Collection<int, string>  $visitDates  "Y-m-d" strings, any order, duplicates allowed
     */
    public static function streakDays(Collection $visitDates, ?Carbon $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $days = $visitDates->unique()->flip();

        $cursor = $days->has($today->toDateString()) ? $today : $today->copy()->subDay();
        $streak = 0;

        while ($days->has($cursor->toDateString())) {
            $streak++;
            $cursor = $cursor->copy()->subDay();
        }

        return $streak;
    }

    /**
     * Visits per week (Monday to Sunday) for the last $weeks weeks, oldest first, shaped for the bar chart.
     *
     * @return list<array{label: string, axis: string, value: int, text: string, short: string}>
     */
    public function weeklyVisits(User $customer, int $weeks = 12): array
    {
        $first = now()->startOfWeek()->subWeeks($weeks - 1);
        $buckets = [];

        for ($i = 0; $i < $weeks; $i++) {
            $start = $first->copy()->addWeeks($i);
            $buckets[$start->toDateString()] = ['label' => 'Week of '.$start->format('d M Y'), 'axis' => $start->format('d M'), 'value' => 0];
        }

        $dates = Attendance::query()->where('customer_id', $customer->id)->where('checked_in_at', '>=', $first)->pluck('checked_in_at');

        foreach ($dates as $at) {
            $key = Carbon::parse($at)->startOfWeek()->toDateString();

            if (isset($buckets[$key])) {
                $buckets[$key]['value']++;
            }
        }

        return collect($buckets)->map(fn (array $b) => $b + [
            'text' => $b['value'].' '.($b['value'] === 1 ? 'visit' : 'visits'),
            'short' => (string) $b['value'],
        ])->values()->all();
    }

    /**
     * @return array{this_week: int, this_month: int, total: int, last_visit: ?Attendance, streak: int, today: ?Attendance}
     */
    public function forCustomer(User $customer): array
    {
        $visits = Attendance::query()->where('customer_id', $customer->id);

        $dates = (clone $visits)
            ->where('checked_in_at', '>=', now()->subDays(400))
            ->pluck('checked_in_at')
            ->map(fn ($at) => Carbon::parse($at)->toDateString());

        return [
            'this_week' => (clone $visits)->where('checked_in_at', '>=', now()->startOfWeek())->count(),
            'this_month' => (clone $visits)->where('checked_in_at', '>=', now()->startOfMonth())->count(),
            'total' => (clone $visits)->count(),
            'last_visit' => (clone $visits)->latest('checked_in_at')->first(),
            'streak' => self::streakDays($dates),
            'today' => (clone $visits)->onDate(now())->latest('checked_in_at')->first(),
        ];
    }
}

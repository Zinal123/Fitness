<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\ExerciseCompletion;
use App\Models\ScheduledExercise;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a trainer sees on the dashboard: their own clients (not the whole gym), who to follow up with,
 * who has a workout today, and the classes they teach this week. Each part is only built when the
 * trainer's role allows the screen it links to.
 */
class TrainerDashboard
{
    /** A client with no visit for this many days (or never, once they have been a member this long) needs a nudge. */
    public const QUIET_DAYS = 7;

    /** Most names listed per block; the full lists are one click away. */
    public const LIST_LIMIT = 8;

    /**
     * @return array{
     *     clients: int,
     *     withoutPlan: int,
     *     today: ?Collection,
     *     quiet: ?Collection,
     *     quietTotal: int,
     *     classes: ?Collection,
     * }
     */
    public function for(User $trainer): array
    {
        $clients = User::query()
            ->role(RoleName::Customer->value)
            ->where('trainer_id', $trainer->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.avatar', 'users.created_at']);

        $ids = $clients->pluck('id');
        // A "plan" is what a trainer assigned: a client who only added their own exercises still needs one.
        $planned = ScheduledExercise::query()->fromTrainer()->whereIn('customer_id', $ids)->selectRaw('customer_id, count(*) as n')->groupBy('customer_id')->pluck('n', 'customer_id');

        $quiet = $trainer->can('attendance.view') ? $this->quietClients($clients) : null;

        return [
            'clients' => $clients->count(),
            'withoutPlan' => $clients->filter(fn (User $c) => ! $planned->has($c->id))->count(),
            'today' => $trainer->can('schedules.view') ? $this->todaysWorkouts($clients, $trainer) : null,
            'quiet' => $quiet?->take(self::LIST_LIMIT)->values(),
            'quietTotal' => $quiet?->count() ?? 0,
            'classes' => $trainer->can('classes.view') ? $this->classesThisWeek($trainer) : null,
        ];
    }

    /**
     * Clients who have not visited for QUIET_DAYS or more, longest gap first. Someone who joined less than that long ago
     * and has not visited yet is not listed: they are new, not lapsed.
     *
     * @return Collection<int, array{customer: User, days: ?int, last: ?Carbon}>
     */
    private function quietClients(Collection $clients): Collection
    {
        $last = Attendance::query()
            ->whereIn('customer_id', $clients->pluck('id'))
            ->selectRaw('customer_id, max(checked_in_at) as last_visit')
            ->groupBy('customer_id')
            ->pluck('last_visit', 'customer_id')
            ->map(fn ($at) => Carbon::parse($at));

        $today = now()->startOfDay();

        return $clients
            ->map(function (User $customer) use ($last, $today) {
                $at = $last->get($customer->id);

                return ['customer' => $customer, 'last' => $at, 'days' => $at ? (int) $at->copy()->startOfDay()->diffInDays($today) : null];
            })
            ->filter(fn (array $row) => $row['last'] === null
                ? $row['customer']->created_at->copy()->startOfDay()->diffInDays($today) >= self::QUIET_DAYS
                : $row['days'] >= self::QUIET_DAYS)
            // Never visited first, then the longest gap.
            ->sortByDesc(fn (array $row) => $row['days'] ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * Clients with something planned for today: how much, how much is ticked off, and whether they are at the gym.
     *
     * @return Collection<int, array{customer: User, planned: int, done: int, inside: bool, visited: bool}>
     */
    private function todaysWorkouts(Collection $clients, User $trainer): Collection
    {
        $ids = $clients->pluck('id');

        $planned = ScheduledExercise::query()
            ->fromTrainer()
            ->whereIn('customer_id', $ids)->where('day_of_week', ScheduledExercise::today())
            ->selectRaw('customer_id, count(*) as n')->groupBy('customer_id')->pluck('n', 'customer_id');

        $done = ExerciseCompletion::query()
            ->whereHas('scheduledExercise', fn ($q) => $q->fromTrainer())
            ->whereIn('customer_id', $planned->keys())->where('completed_on', now()->toDateString())
            ->selectRaw('customer_id, count(*) as n')->groupBy('customer_id')->pluck('n', 'customer_id');

        $canSeeVisits = $trainer->can('attendance.view');
        $visitedToday = $canSeeVisits ? Attendance::onDate(now())->whereIn('customer_id', $planned->keys())->pluck('customer_id')->flip() : collect();
        $inside = $canSeeVisits ? Attendance::inside()->whereIn('customer_id', $planned->keys())->pluck('customer_id')->flip() : collect();

        return $clients
            ->filter(fn (User $c) => $planned->has($c->id))
            ->map(fn (User $c) => [
                'customer' => $c,
                'planned' => (int) $planned[$c->id],
                'done' => min((int) ($done[$c->id] ?? 0), (int) $planned[$c->id]),
                'inside' => $inside->has($c->id),
                'visited' => $visitedToday->has($c->id),
            ])
            ->values();
    }

    /**
     * Sessions of the classes this trainer teaches, from now until a week ahead.
     *
     * @return Collection<int, ClassSession> each with taken_count
     */
    private function classesThisWeek(User $trainer): Collection
    {
        return ClassSession::query()
            ->with('gymClass:id,name,capacity,trainer_id')
            ->withCount(['bookings as taken_count' => fn ($q) => $q->whereIn('status', ClassBooking::HOLDING)])
            ->whereHas('gymClass', fn ($q) => $q->where('trainer_id', $trainer->id)->where('is_active', true))
            ->notCancelled()
            ->where('starts_at', '>=', now())
            ->where('starts_at', '<=', now()->addDays(7)->endOfDay())
            ->orderBy('starts_at')
            ->get();
    }
}

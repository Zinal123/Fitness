<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Concerns\EnsuresManagedCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ScheduledExerciseRequest;
use App\Models\Attendance;
use App\Models\ClientNote;
use App\Models\Exercise;
use App\Models\ExerciseCompletion;
use App\Models\ScheduledExercise;
use App\Models\ScheduleTemplate;
use App\Models\User;
use App\Services\ExerciseSuggester;
use App\Services\ScheduleAssigner;
use App\Services\ScheduleOrder;
use App\Services\WeeklyProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Trainers build each customer's weekly exercise schedule here.
 * Routes are guarded by "can:schedules.*" middleware (see routes/web.php).
 */
class ScheduleController extends Controller
{
    use EnsuresManagedCustomer;

    /** Customers with a summary of their schedule: all of them for admins, only their own clients for a trainer. */
    public function index(Request $request): View
    {
        $unassigned = $request->boolean('unassigned') && $request->user()->can('schedules.all');

        $customers = User::query()
            ->role(RoleName::Customer->value)
            ->managedBy($request->user())
            ->when($unassigned, fn ($q) => $q->whereNull('trainer_id'))
            ->with('trainer:id,name')
            ->search($request->query('search'))
            ->withCount(['scheduledExercises' => fn ($q) => $q->fromTrainer()])
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        // How many different weekdays each listed customer has something scheduled on.
        $daysCovered = ScheduledExercise::query()
            ->fromTrainer()
            ->whereIn('customer_id', $customers->pluck('id'))
            ->selectRaw('customer_id, count(distinct day_of_week) as days')
            ->groupBy('customer_id')
            ->pluck('days', 'customer_id');

        // Exercises each listed customer ticked off this week (Mon-Sun).
        $weekStart = now()->startOfWeek();
        $doneThisWeek = ExerciseCompletion::query()
            ->whereHas('scheduledExercise', fn ($q) => $q->fromTrainer())
            ->whereIn('customer_id', $customers->pluck('id'))
            ->whereBetween('completed_on', [$weekStart->toDateString(), $weekStart->copy()->addDays(6)->toDateString()])
            ->selectRaw('customer_id, count(*) as done')
            ->groupBy('customer_id')
            ->pluck('done', 'customer_id');

        // When each listed customer last came to the gym, so a trainer can spot clients who stopped coming.
        $lastVisits = $request->user()->can('attendance.view')
            ? Attendance::query()
                ->whereIn('customer_id', $customers->pluck('id'))
                ->selectRaw('customer_id, max(checked_in_at) as last_visit')
                ->groupBy('customer_id')
                ->pluck('last_visit', 'customer_id')
                ->map(fn ($at) => Carbon::parse($at))
            : null;

        return view('admin.schedules.index', compact('customers', 'daysCovered', 'doneThisWeek', 'unassigned', 'lastVisits'));
    }

    /** One customer's week at a glance + the form to assign exercises. */
    public function show(User $customer): View
    {
        $this->ensureCustomer($customer);

        $byDay = $customer->scheduledExercises()
            ->with(['exercise', 'trainer'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // What the client added themselves is shown apart, read-only, and is not part of the plan or its progress.
        [$own, $plan] = $byDay->partition(fn (ScheduledExercise $i) => $i->by_member);
        $byDay = $plan->groupBy('day_of_week');
        $cautions = [];

        // Health details only for staff who may read the fitness profile.
        if (auth()->user()->can('fitness_profiles.view')) {
            $limitations = $customer->fitnessProfile?->limitations ?? [];

            foreach ($own as $item) {
                $cautions[$item->id] = app(ExerciseSuggester::class)->cautionLabels($item->exercise, $limitations);
            }
        }

        $progress = new WeeklyProgress($customer);

        // The latest staff notes, so what the last trainer saw is in front of the next one.
        $notes = auth()->user()->can('client_notes.view')
            ? ClientNote::with('author:id,name')->where('customer_id', $customer->id)->orderByDesc('noted_on')->orderByDesc('id')->limit(3)->get()
            : null;

        $actor = auth()->user();

        return view('admin.schedules.show', [
            'customer' => $customer,
            // Other clients whose schedule can be copied here, and the saved templates (only what this trainer may use).
            'sources' => $actor->can('schedules.create')
                ? User::role(RoleName::Customer->value)->managedBy($actor)->whereKeyNot($customer->id)
                    ->whereHas('scheduledExercises', fn ($q) => $q->fromTrainer())
                    ->withCount(['scheduledExercises' => fn ($q) => $q->fromTrainer()])
                    ->orderBy('name')->get(['users.id', 'users.name'])
                : collect(),
            'templates' => $actor->can('schedule_templates.view') && $actor->can('schedules.create')
                ? ScheduleTemplate::withCount('items')->with('creator:id,name')->orderBy('name')->get()
                : collect(),
            'notes' => $notes,
            'noteCount' => $notes === null ? 0 : ClientNote::where('customer_id', $customer->id)->count(),
            'byDay' => $byDay,
            'ownByDay' => $own->groupBy('day_of_week'),
            'cautions' => $cautions,
            'progress' => $progress,
            'week' => $progress->summary($byDay),
            'exercises' => Exercise::active()->orderBy('name')->get(['id', 'name', 'muscle_group']),
        ]);
    }

    public function store(ScheduledExerciseRequest $request, User $customer, ScheduleAssigner $assigner): RedirectResponse
    {
        $this->ensureCustomer($customer);

        $data = $request->safe()->only(['exercise_id', 'sets', 'reps', 'duration_minutes', 'rest_seconds', 'notes']);
        $added = 0;

        foreach ($request->validated('days') as $day) {
            $added += $assigner->assign($customer->id, (int) $data['exercise_id'], (int) $day, Arr::except($data, 'exercise_id'), $request->user()->id) ? 1 : 0;
        }

        $skipped = count($request->validated('days')) - $added;
        $message = "Added to {$added} ".str('day')->plural($added).'.'
            .($skipped ? " {$skipped} skipped: already scheduled." : '');

        // Quick-add from the suggestions page returns there (and keeps the previewed phase).
        $back = $request->input('return_to') === 'suggestions'
            ? route('admin.schedules.suggestions', array_filter(['customer' => $customer, 'phase' => $request->input('phase')]))
            : route('admin.schedules.show', $customer);

        return redirect()->to($back)->with($added ? 'success' : 'error', $message);
    }

    public function edit(User $customer, ScheduledExercise $item): View
    {
        $this->ensureCustomer($customer);
        $this->ensureBelongsTo($customer, $item);

        return view('admin.schedules.edit', [
            'customer' => $customer,
            'item' => $item->load('exercise'),
            'exercises' => Exercise::active()->orWhere('id', $item->exercise_id)->orderBy('name')->get(['id', 'name', 'muscle_group']),
        ]);
    }

    public function update(ScheduledExerciseRequest $request, User $customer, ScheduledExercise $item, ScheduleOrder $order, ScheduleAssigner $assigner): RedirectResponse
    {
        $this->ensureCustomer($customer);
        $this->ensureBelongsTo($customer, $item);

        $data = $request->validated();
        $day = (int) $data['day_of_week'];
        $position = isset($data['position']) ? (int) $data['position'] : null;
        $dayChanged = $day !== $item->day_of_week;
        unset($data['day_of_week'], $data['position']);

        DB::transaction(function () use ($item, $data, $day, $position, $dayChanged, $order, $assigner) {
            $assigner->makeRoom($item, (int) ($data['exercise_id'] ?? $item->exercise_id), $day);

            $item->update($data);

            // Same day and no position given: leave the order alone. Otherwise (re)place it so positions stay 1..n.
            if ($dayChanged || $position !== null) {
                $order->place($item, $day, $position);
            }
        });

        return redirect()->to(route('admin.schedules.show', $customer).'#day-'.$day)->with('success', 'Schedule updated.');
    }

    /** Move an exercise one step earlier ("up") or later ("down") within its day. */
    public function move(Request $request, User $customer, ScheduledExercise $item, ScheduleOrder $order): RedirectResponse
    {
        $this->ensureCustomer($customer);
        $this->ensureBelongsTo($customer, $item);

        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        $order->move($item, $direction);

        return redirect()->to(route('admin.schedules.show', $customer).'#day-'.$item->day_of_week);
    }

    public function destroy(User $customer, ScheduledExercise $item, ScheduleOrder $order): RedirectResponse
    {
        $this->ensureCustomer($customer);
        $this->ensureBelongsTo($customer, $item);

        $item->delete();
        $order->compact($customer->id, $item->day_of_week); // close the gap so the routine stays 1, 2, 3 ...

        return redirect()->to(route('admin.schedules.show', $customer).'#day-'.$item->day_of_week)->with('success', 'Exercise removed from the schedule.');
    }

    /** The item is on this client's trainer plan. What the client added themselves cannot be changed by staff. */
    private function ensureBelongsTo(User $customer, ScheduledExercise $item): void
    {
        abort_unless($item->customer_id === $customer->id && ! $item->by_member, 404);
    }
}

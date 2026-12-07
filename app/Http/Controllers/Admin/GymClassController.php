<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GymClassRequest;
use App\Exceptions\ClassBookingException;
use App\Models\GymClass;
use App\Models\User;
use App\Services\ClassTimetable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin: the group classes on offer, and adding dated sessions to the timetable.
 * Permissions are set on the routes (classes.view / create / edit / delete).
 */
class GymClassController extends Controller
{
    public function index(): View
    {
        $classes = GymClass::query()
            ->with('trainer')
            ->withCount(['sessions as upcoming_sessions_count' => fn ($q) => $q->upcoming()->notCancelled()])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('admin.classes.index', compact('classes'));
    }

    public function create(): View
    {
        return view('admin.classes.create', ['trainers' => $this->trainers()]);
    }

    public function store(GymClassRequest $request): RedirectResponse
    {
        $class = GymClass::create($request->validated());

        return redirect()->route('admin.classes.index')->with('success', "Class {$class->name} created. Add sessions to put it on the timetable.");
    }

    public function edit(GymClass $gymClass): View
    {
        return view('admin.classes.edit', ['gymClass' => $gymClass, 'trainers' => $this->trainers($gymClass)]);
    }

    public function update(GymClassRequest $request, GymClass $gymClass): RedirectResponse
    {
        // Sessions already on the timetable keep the length they were created with.
        $gymClass->update($request->validated());

        return redirect()->route('admin.classes.index')->with('success', "Class {$gymClass->name} updated.");
    }

    public function destroy(GymClass $gymClass): RedirectResponse
    {
        if ($gymClass->sessions()->exists()) {
            return back()->with('error', "{$gymClass->name} has sessions on the timetable. Mark it inactive instead of deleting it.");
        }

        $gymClass->delete();

        return redirect()->route('admin.classes.index')->with('success', "Class {$gymClass->name} deleted.");
    }

    /** Add one session, or the same weekday and time for several weeks. */
    public function storeSessions(Request $request, GymClass $gymClass, ClassTimetable $timetable): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'weeks' => ['required', 'integer', 'between:1,'.(int) config('gym.classes.max_repeat_weeks')],
        ]);

        try {
            ['created' => $created, 'skipped' => $skipped] = $timetable->addSessions($gymClass, $data['date'], $data['time'], (int) $data['weeks']);
        } catch (ClassBookingException $e) {
            // An inactive class is a notice; a first session in the past is a mistake in the time box.
            return $gymClass->is_active
                ? back()->withInput()->withErrors(['time' => $e->getMessage()])
                : back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.sessions.index', ['class' => $gymClass->id])
            ->with('success', "Added {$created} ".str('session')->plural($created)." of {$gymClass->name}".($skipped ? " ({$skipped} already existed)." : '.'));
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function trainers(?GymClass $current = null)
    {
        return User::role(RoleName::Trainer->value)
            ->where(fn ($q) => $q->where('is_active', true)->when($current?->trainer_id, fn ($q2, $id) => $q2->orWhere('id', $id)))
            ->orderBy('name')
            ->get();
    }
}

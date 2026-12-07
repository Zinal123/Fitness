<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ClassBookingException;
use App\Http\Controllers\Controller;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Services\ClassBookingService;
use App\Services\ClassTimetable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A trainer's own classes: see them, add sessions, change a session's places or cancel it.
 * Routes are guarded by "can:teaching.view" / "can:teaching.manage". Only classes the person teaches (the class's trainer)
 * are reachable; any other class answers 404, the same as one that does not exist.
 */
class TeachingController extends Controller
{
    public function __construct(private ClassBookingService $bookings, private ClassTimetable $timetable)
    {
    }

    public function index(Request $request): View
    {
        $classes = GymClass::query()
            ->where('trainer_id', $request->user()->id)
            ->withCount(['sessions as upcoming_count' => fn ($q) => $q->upcoming()->notCancelled()])
            ->with(['sessions' => fn ($q) => $q->upcoming()->notCancelled()->orderBy('starts_at')->limit(1)])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('admin.teaching.index', compact('classes'));
    }

    public function show(Request $request, GymClass $gymClass): View
    {
        $this->ownClass($request, $gymClass);

        $counts = [
            'bookings as booked_count' => fn ($q) => $q->whereIn('status', ClassBooking::HOLDING),
            'bookings as waitlist_count' => fn ($q) => $q->where('status', ClassBooking::WAITLISTED),
            'bookings as attended_count' => fn ($q) => $q->where('status', ClassBooking::ATTENDED),
        ];

        return view('admin.teaching.show', [
            'gymClass' => $gymClass,
            'upcoming' => $gymClass->sessions()->withCount($counts)->where('starts_at', '>', now())->orderBy('starts_at')->limit(60)->get(),
            'past' => $gymClass->sessions()->withCount($counts)->where('starts_at', '<=', now())->orderByDesc('starts_at')->limit(5)->get(),
            'maxWeeks' => (int) config('gym.classes.max_repeat_weeks'),
        ]);
    }

    public function storeSessions(Request $request, GymClass $gymClass): RedirectResponse
    {
        $this->ownClass($request, $gymClass);

        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],
            'weeks' => ['required', 'integer', 'between:1,'.(int) config('gym.classes.max_repeat_weeks')],
        ]);

        try {
            ['created' => $created, 'skipped' => $skipped] = $this->timetable->addSessions($gymClass, $data['date'], $data['time'], (int) $data['weeks']);
        } catch (ClassBookingException $e) {
            return back()->withInput()->withErrors(['time' => $e->getMessage()]);
        }

        return redirect()->route('admin.teaching.show', $gymClass)
            ->with('success', "Added {$created} ".str('session')->plural($created).($skipped ? " ({$skipped} already existed)." : '.'));
    }

    public function capacity(Request $request, ClassSession $classSession): RedirectResponse
    {
        $this->ownSession($request, $classSession);

        $data = $request->validate(['capacity' => ['nullable', 'integer', 'between:1,500']]);

        try {
            $this->bookings->setCapacity($classSession, isset($data['capacity']) ? (int) $data['capacity'] : null);
        } catch (ClassBookingException $e) {
            return back()->withErrors(['capacity_'.$classSession->id => $e->getMessage()]);
        }

        return back()->with('success', 'Places updated.');
    }

    public function cancel(Request $request, ClassSession $classSession): RedirectResponse
    {
        $this->ownSession($request, $classSession);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $released = $this->bookings->cancelSession($classSession, $data['reason'] ?? null, $request->user());
        } catch (ClassBookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Session cancelled. {$released} ".str('member')->plural($released).' told by email.');
    }

    private function ownClass(Request $request, GymClass $gymClass): void
    {
        abort_unless($gymClass->trainer_id !== null && $gymClass->trainer_id === $request->user()->id, 404);
    }

    private function ownSession(Request $request, ClassSession $session): void
    {
        $this->ownClass($request, $session->gymClass);
    }
}

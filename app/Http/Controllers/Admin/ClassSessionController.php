<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ClassBookingException;
use App\Http\Controllers\Controller;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\GymClass;
use App\Models\User;
use App\Services\ClassBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Staff: the timetable, one session's roster, and the actions on it (capacity, cancel, add a member, mark who came).
 * Permissions are set on the routes.
 */
class ClassSessionController extends Controller
{
    public function __construct(private ClassBookingService $bookings)
    {
    }

    public function index(Request $request): View
    {
        $data = $request->validate([
            'class' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = Carbon::parse($data['from'] ?? now()->toDateString())->startOfDay();
        $to = Carbon::parse($data['to'] ?? $from->copy()->addDays(13)->toDateString())->endOfDay();

        $sessions = ClassSession::query()
            ->with('gymClass.trainer')
            ->withCount([
                'bookings as booked_count' => fn ($q) => $q->whereIn('status', ClassBooking::HOLDING),
                'bookings as waitlist_count' => fn ($q) => $q->where('status', ClassBooking::WAITLISTED),
            ])
            ->when($data['class'] ?? null, fn ($q, $id) => $q->where('gym_class_id', $id))
            ->whereBetween('starts_at', [$from, $to])
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (ClassSession $s) => $s->starts_at->toDateString());

        return view('admin.sessions.index', [
            'days' => $sessions,
            'classes' => GymClass::orderBy('name')->get(['id', 'name']),
            'filters' => ['class' => $data['class'] ?? null, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function show(ClassSession $classSession): View
    {
        $classSession->load('gymClass.trainer');

        $bookings = $classSession->bookings()->with('customer')->orderBy('queued_at')->orderBy('id')->get();

        return view('admin.sessions.show', [
            'session' => $classSession,
            'holders' => $bookings->whereIn('status', ClassBooking::HOLDING),
            'waitlist' => $bookings->where('status', ClassBooking::WAITLISTED),
            'cancelled' => $bookings->where('status', ClassBooking::CANCELLED),
            'canMark' => ! $classSession->isCancelled() && $classSession->starts_at->lte(now()->addHour()),
            'members' => User::role('customer')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function capacity(Request $request, ClassSession $classSession): RedirectResponse
    {
        $data = $request->validate(['capacity' => ['nullable', 'integer', 'between:1,500']]);

        try {
            $this->bookings->setCapacity($classSession, isset($data['capacity']) ? (int) $data['capacity'] : null);
        } catch (ClassBookingException $e) {
            return back()->withErrors(['capacity' => $e->getMessage()]);
        }

        return back()->with('success', 'Capacity updated.');
    }

    public function cancel(Request $request, ClassSession $classSession): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $released = $this->bookings->cancelSession($classSession, $data['reason'] ?? null, $request->user());
        } catch (ClassBookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.sessions.index', ['class' => $classSession->gym_class_id])
            ->with('success', "Session cancelled. {$released} ".str('member')->plural($released).' told by email.');
    }
}

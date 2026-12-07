<?php

namespace App\Http\Controllers;

use App\Exceptions\ClassBookingException;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Services\ClassBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer portal: the timetable, and booking or cancelling my own places. A customer only ever touches their own bookings.
 */
class MyClassesController extends Controller
{
    public function __construct(private ClassBookingService $bookings)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $until = now()->addDays((int) config('gym.classes.booking_window_days'))->endOfDay();

        $sessions = ClassSession::query()
            ->with('gymClass.trainer')
            ->withCount(['bookings as taken_count' => fn ($q) => $q->whereIn('status', ClassBooking::HOLDING)])
            ->upcoming()->notCancelled()
            ->whereHas('gymClass', fn ($q) => $q->where('is_active', true))
            ->where('starts_at', '<=', $until)
            ->orderBy('starts_at')
            ->get();

        $mine = ClassBooking::live()
            ->where('customer_id', $user->id)
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->get()
            ->keyBy('class_session_id');

        // Position in each waitlist I am on (1 = next in line).
        $positions = [];
        foreach ($mine->where('status', ClassBooking::WAITLISTED) as $booking) {
            $positions[$booking->id] = ClassBooking::where('class_session_id', $booking->class_session_id)
                ->where('status', ClassBooking::WAITLISTED)
                ->where(fn ($q) => $q->where('queued_at', '<', $booking->queued_at)->orWhere(fn ($q2) => $q2->where('queued_at', $booking->queued_at)->where('id', '<=', $booking->id)))
                ->count();
        }

        $history = ClassBooking::with('session.gymClass')
            ->where('customer_id', $user->id)
            ->whereHas('session', fn ($q) => $q->where('starts_at', '<=', now()))
            ->latest('id')->limit(10)->get();

        return view('my-classes', [
            'days' => $sessions->groupBy(fn (ClassSession $s) => $s->starts_at->toDateString()),
            'mine' => $mine,
            'positions' => $positions,
            'history' => $history,
            'problem' => $this->bookings->membershipProblem($user, now()),
        ]);
    }

    public function book(Request $request, ClassSession $classSession): RedirectResponse
    {
        try {
            $booking = $this->bookings->book($request->user(), $classSession, $request->user());
        } catch (ClassBookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $booking->status === ClassBooking::WAITLISTED
            ? 'The session is full, so you are on the waitlist. We will email you if a place opens.'
            : "You are booked into {$booking->session->gymClass->name} on {$booking->session->starts_at->format('D, d M \a\t H:i')}.");
    }

    public function cancel(Request $request, ClassBooking $booking): RedirectResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 404);

        try {
            $this->bookings->cancel($booking, $request->user());
        } catch (ClassBookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Your place was cancelled.');
    }
}

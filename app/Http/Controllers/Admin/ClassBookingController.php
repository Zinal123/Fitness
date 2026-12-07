<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ClassBookingException;
use App\Http\Controllers\Controller;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\User;
use App\Services\ClassBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Staff actions on one booking: add a member to a session, mark who came, cancel a place on their behalf.
 */
class ClassBookingController extends Controller
{
    public function __construct(private ClassBookingService $bookings)
    {
    }

    public function store(Request $request, ClassSession $classSession): RedirectResponse
    {
        $data = $request->validate(['customer_id' => ['required', 'integer', 'exists:users,id']]);
        $customer = User::findOrFail($data['customer_id']);

        try {
            $booking = $this->bookings->book($customer, $classSession, $request->user());
        } catch (ClassBookingException $e) {
            return back()->withInput()->withErrors(['customer_id' => $e->getMessage()]);
        }

        return back()->with('success', $booking->status === ClassBooking::WAITLISTED
            ? "{$customer->name} is on the waitlist."
            : "{$customer->name} is booked in.");
    }

    public function attended(Request $request, ClassBooking $booking): RedirectResponse
    {
        return $this->mark($booking, fn () => $this->bookings->markAttended($booking, $request->user()), 'marked as attended');
    }

    public function noShow(Request $request, ClassBooking $booking): RedirectResponse
    {
        return $this->mark($booking, fn () => $this->bookings->markNoShow($booking, $request->user()), 'marked as a no-show');
    }

    public function destroy(Request $request, ClassBooking $booking): RedirectResponse
    {
        $booking->loadMissing('customer');

        try {
            $promoted = $this->bookings->cancel($booking, $request->user());
        } catch (ClassBookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$booking->customer->name}'s place was cancelled".($promoted->isNotEmpty() ? ' and the next person on the waitlist was told.' : '.'));
    }

    private function mark(ClassBooking $booking, \Closure $action, string $what): RedirectResponse
    {
        $booking->loadMissing('customer');

        try {
            $action();
        } catch (ClassBookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$booking->customer->name} {$what}.");
    }
}

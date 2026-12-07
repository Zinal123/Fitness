<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\CheckInException;
use App\Exceptions\ClassBookingException;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\ClassBookingPromotedNotification;
use App\Notifications\ClassSessionCancelledNotification;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The rules for group-class places.
 *
 *  - only active customers with a membership that covers the day of the session can book;
 *  - a full session puts the member on its waitlist; when a place opens, the longest-waiting member gets it;
 *  - nobody holds two places in the same session, and nobody can book a session that has started or was cancelled;
 *  - members may cancel until the session starts; cancelling close to the start is recorded as "late";
 *  - staff mark who came; the visit is also logged in attendance when it can be.
 */
class ClassBookingService
{
    public function __construct(private CheckInService $checkIns)
    {
    }

    /**
     * @throws ClassBookingException
     */
    public function book(User $customer, ClassSession $session, User $actor): ClassBooking
    {
        $booking = DB::transaction(function () use ($customer, $session, $actor) {
            // Lock the session so two people taking the last place at once cannot both get it.
            $session = ClassSession::query()->with('gymClass')->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($session->isCancelled()) {
                throw new ClassBookingException('This session has been cancelled.');
            }

            if ($session->hasStarted()) {
                throw new ClassBookingException('This session has already started.');
            }

            if (! $session->gymClass->is_active) {
                throw new ClassBookingException('This class is no longer running.');
            }

            if (! $customer->is_active || ! $customer->hasRole(RoleName::Customer->value)) {
                throw new ClassBookingException("{$customer->name} cannot book classes.");
            }

            $problem = $this->membershipProblem($customer, $session->starts_at);

            if ($problem !== null) {
                throw new ClassBookingException($problem);
            }

            $existing = ClassBooking::live()->where('class_session_id', $session->id)->where('customer_id', $customer->id)->first();

            if ($existing || ClassBooking::whereIn('status', [ClassBooking::ATTENDED, ClassBooking::NO_SHOW])->where('class_session_id', $session->id)->where('customer_id', $customer->id)->exists()) {
                throw new ClassBookingException($existing?->status === ClassBooking::WAITLISTED ? 'You are already on the waitlist for this session.' : 'You already have a place in this session.');
            }

            $full = $session->takenCount() >= $session->seats;

            $booking = ClassBooking::create([
                'class_session_id' => $session->id,
                'customer_id' => $customer->id,
                'status' => $full ? ClassBooking::WAITLISTED : ClassBooking::BOOKED,
                'booked_by' => $actor->id,
                'queued_at' => now(),
            ]);

            return $booking;
        });

        return $booking->load('session.gymClass');
    }

    /**
     * Cancel a place or a waitlist spot. Returns the bookings that moved up from the waitlist (already notified).
     *
     * @return Collection<int, ClassBooking>
     *
     * @throws ClassBookingException
     */
    public function cancel(ClassBooking $booking, User $actor): Collection
    {
        $promoted = DB::transaction(function () use ($booking, $actor) {
            $session = ClassSession::query()->with('gymClass')->whereKey($booking->class_session_id)->lockForUpdate()->firstOrFail();
            $booking = ClassBooking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $booking->isLive()) {
                throw new ClassBookingException('This booking is already '.str_replace('_', '-', $booking->status).' and cannot be cancelled.');
            }

            if ($session->hasStarted()) {
                throw new ClassBookingException('This session has already started. Ask the front desk if you could not come.');
            }

            $wasBooked = $booking->status === ClassBooking::BOOKED;
            $late = $wasBooked && $session->starts_at->lt(now()->addHours((int) config('gym.classes.late_cancel_hours')));

            $booking->update(['status' => ClassBooking::CANCELLED, 'cancelled_at' => now(), 'late_cancel' => $late]);

            if ($late) {
                Audit::record('class_booking.late_cancel', $booking, "{$actor->name} cancelled a place in {$session->gymClass->name} on {$session->starts_at->format('d M H:i')} at short notice", [], $actor->id);
            }

            return $wasBooked ? $this->fillFromWaitlist($session) : collect();
        });

        $this->notifyPromoted($promoted);

        return $promoted;
    }

    /**
     * Cancel a whole session: everyone with a place or a waitlist spot is released and told.
     *
     * @throws ClassBookingException
     */
    public function cancelSession(ClassSession $session, ?string $reason, User $actor): int
    {
        $affected = DB::transaction(function () use ($session, $reason) {
            $session = ClassSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($session->isCancelled()) {
                throw new ClassBookingException('This session is already cancelled.');
            }

            if ($session->hasStarted()) {
                throw new ClassBookingException('This session has already started, so it cannot be cancelled.');
            }

            $session->update(['cancelled_at' => now(), 'cancel_reason' => $reason ? trim($reason) : null]);

            $bookings = $session->bookings()->live()->with('customer')->get();

            foreach ($bookings as $booking) {
                $booking->update(['status' => ClassBooking::CANCELLED, 'cancelled_at' => now(), 'late_cancel' => false]);
            }

            return $bookings;
        });

        foreach ($affected as $booking) {
            try {
                $booking->customer->notify(new ClassSessionCancelledNotification($session->fresh('gymClass'), $reason));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $affected->count();
    }

    /**
     * Change how many can join one session. It cannot go below the places already taken; more places pull people off the waitlist.
     *
     * @throws ClassBookingException
     */
    public function setCapacity(ClassSession $session, ?int $capacity): void
    {
        $promoted = DB::transaction(function () use ($session, $capacity) {
            $session = ClassSession::query()->with('gymClass')->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($capacity !== null && $capacity < $session->takenCount()) {
                throw new ClassBookingException("{$session->takenCount()} places are already taken, so the capacity cannot be lower than that.");
            }

            $session->update(['capacity' => $capacity]);

            return $session->isCancelled() || $session->hasStarted() ? collect() : $this->fillFromWaitlist($session);
        });

        $this->notifyPromoted($promoted);
    }

    /**
     * Staff: mark that a booked member came. Also records the visit in attendance when the member can be checked in.
     *
     * @throws ClassBookingException
     */
    public function markAttended(ClassBooking $booking, User $staff): ClassBooking
    {
        $booking->loadMissing('session.gymClass', 'customer');
        $this->assertCanMark($booking);

        $booking->update(['status' => ClassBooking::ATTENDED, 'attended_at' => now()]);

        $visitedToday = Attendance::where('customer_id', $booking->customer_id)->where('checked_in_at', '>=', Membership::today())->exists();

        if (! $visitedToday) {
            try {
                $this->checkIns->checkIn($booking->customer, $staff);
            } catch (CheckInException) {
                // The class attendance still stands; the front desk can sort out the visit record.
            }
        }

        return $booking;
    }

    /**
     * @throws ClassBookingException
     */
    public function markNoShow(ClassBooking $booking, User $staff): ClassBooking
    {
        $booking->loadMissing('session.gymClass');
        $this->assertCanMark($booking);

        $booking->update(['status' => ClassBooking::NO_SHOW, 'attended_at' => null]);

        return $booking;
    }

    /** Why this customer cannot attend a session on $when, or null if they can. */
    public function membershipProblem(User $customer, Carbon $when): ?string
    {
        $day = $when->copy()->startOfDay();

        $covering = Membership::notCancelled()
            ->where('customer_id', $customer->id)
            ->where('starts_on', '<=', $day->toDateString())
            ->where('ends_on', '>=', $day->toDateString())
            ->with('freezes')
            ->get();

        if ($covering->isEmpty()) {
            $running = $this->checkIns->problem($customer);

            return $running === null
                ? 'Your membership ends before this session. Renew it to book.'
                : $running.' You need a valid membership to book classes.';
        }

        $usable = $covering->first(fn (Membership $m) => $m->freezes->doesntContain(fn ($f) => $f->starts_on->lte($day) && $f->ends_on->gte($day)));

        return $usable ? null : 'Your membership is frozen on the day of this session.';
    }

    /**
     * @throws ClassBookingException
     */
    private function assertCanMark(ClassBooking $booking): void
    {
        if (! in_array($booking->status, [ClassBooking::BOOKED, ClassBooking::ATTENDED, ClassBooking::NO_SHOW], true)) {
            throw new ClassBookingException('Only members with a place can be marked.');
        }

        if ($booking->session->isCancelled()) {
            throw new ClassBookingException('This session was cancelled.');
        }

        if ($booking->session->starts_at->gt(now()->addHour())) {
            throw new ClassBookingException('Attendance can be marked from one hour before the session starts.');
        }
    }

    /**
     * Give free places to the longest-waiting members who are still eligible. Call inside a transaction with the session locked.
     *
     * @return Collection<int, ClassBooking>
     */
    private function fillFromWaitlist(ClassSession $session): Collection
    {
        $promoted = collect();

        if ($session->isCancelled() || $session->hasStarted()) {
            return $promoted;
        }

        $free = $session->seats - $session->takenCount();

        if ($free <= 0) {
            return $promoted;
        }

        $waiting = $session->bookings()->where('status', ClassBooking::WAITLISTED)->with('customer')->orderBy('queued_at')->orderBy('id')->get();

        foreach ($waiting as $booking) {
            if ($free <= 0) {
                break;
            }

            // Someone whose membership lapsed or who left the gym while waiting is skipped, not promoted.
            if (! $booking->customer->is_active || $this->membershipProblem($booking->customer, $session->starts_at) !== null) {
                continue;
            }

            $booking->update(['status' => ClassBooking::BOOKED]);
            $promoted->push($booking);
            $free--;
        }

        return $promoted;
    }

    /** @param  Collection<int, ClassBooking>  $promoted */
    private function notifyPromoted(Collection $promoted): void
    {
        foreach ($promoted as $booking) {
            try {
                $booking->customer->notify(new ClassBookingPromotedNotification($booking->load('session.gymClass')));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}

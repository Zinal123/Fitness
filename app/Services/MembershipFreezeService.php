<?php

namespace App\Services;

use App\Exceptions\FreezeException;
use App\Models\Membership;
use App\Models\MembershipFreeze;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pausing a membership. While frozen the member cannot be checked in; the membership's end date moves back by the
 * frozen days so nothing is lost. Ending a freeze early gives the unused days back.
 */
class MembershipFreezeService
{
    /**
     * @throws FreezeException
     */
    public function freeze(Membership $membership, Carbon|string $startsOn, int $days, ?string $reason, User $staff): MembershipFreeze
    {
        return DB::transaction(function () use ($membership, $startsOn, $days, $reason, $staff) {
            $membership = Membership::query()->whereKey($membership->id)->lockForUpdate()->firstOrFail();
            $start = Carbon::parse($startsOn)->startOfDay();
            $newEnd = $this->assertCanFreeze($membership, $start, $days);
            $end = $start->copy()->addDays($days - 1);

            $freeze = $membership->freezes()->create([
                'starts_on' => $start,
                'ends_on' => $end,
                'days' => $days,
                'reason' => filled($reason) ? trim($reason) : null,
                'created_by' => $staff->id,
            ]);

            $membership->update(['ends_on' => $newEnd]);

            Audit::record('membership.frozen', $membership, "Membership #{$membership->id} frozen {$start->format('d M')} to {$end->format('d M Y')} ({$days} days), now ends {$newEnd->format('d M Y')}", [], $staff->id);

            return $freeze;
        });
    }

    /**
     * The rules for a pause, without changing anything: also used when a member asks for one.
     *
     * @return Carbon the membership's new end date if it were paused
     *
     * @throws FreezeException
     */
    public function assertCanFreeze(Membership $membership, Carbon $start, int $days): Carbon
    {
        $today = Membership::today();

        $min = max(1, (int) config('gym.freeze.min_days'));
        $perFreeze = (int) config('gym.freeze.max_days_per_freeze');
        $total = (int) config('gym.freeze.max_days_total');

        if ($membership->cancelled_at !== null) {
            throw new FreezeException('A cancelled membership cannot be frozen.');
        }

        if ($membership->ends_on->lt($today)) {
            throw new FreezeException('This membership has already ended, so it cannot be frozen.');
        }

        if ($days < $min || $days > $perFreeze) {
            throw new FreezeException("A freeze must last between {$min} and {$perFreeze} days.");
        }

        $used = (int) $membership->freezes()->sum('days');

        if ($used + $days > $total) {
            $left = max(0, $total - $used);

            throw new FreezeException("A membership can be frozen for {$total} days in total; {$left} ".str('day')->plural($left).' left on this one.');
        }

        if ($start->lt($today)) {
            throw new FreezeException('A freeze cannot start in the past.');
        }

        if ($start->lt($membership->starts_on) || $start->gt($membership->ends_on)) {
            throw new FreezeException('The freeze must start while the membership is running ('.$membership->starts_on->format('d M').' to '.$membership->ends_on->format('d M Y').').');
        }

        $end = $start->copy()->addDays($days - 1);

        $clash = $membership->freezes()
            ->where('starts_on', '<=', $end->toDateString())->where('ends_on', '>=', $start->toDateString())
            ->first();

        if ($clash) {
            throw new FreezeException('This overlaps another freeze ('.$clash->starts_on->format('d M').' to '.$clash->ends_on->format('d M Y').').');
        }

        $newEnd = $membership->ends_on->copy()->addDays($days);

        $next = Membership::overlapping($membership->customer_id, $membership->ends_on->copy()->addDay(), $newEnd, $membership->id)->with('plan')->first();

        if ($next) {
            throw new FreezeException("Moving the end date to {$newEnd->format('d M Y')} would run into the {$next->plan->name} membership that starts on {$next->starts_on->format('d M Y')}. Adjust that one first.");
        }

        return $newEnd;
    }

    /**
     * Ends a freeze now (or cancels one that has not started) and takes the unused days back off the end date.
     *
     * @throws FreezeException
     */
    public function release(MembershipFreeze $freeze, User $staff): void
    {
        DB::transaction(function () use ($freeze, $staff) {
            $membership = Membership::query()->whereKey($freeze->membership_id)->lockForUpdate()->firstOrFail();
            $freeze = MembershipFreeze::query()->whereKey($freeze->id)->lockForUpdate()->firstOrFail();

            if (! $freeze->isReleasable()) {
                throw new FreezeException('That freeze is already over.');
            }

            // The member trains again from today, so a running freeze is kept only up to yesterday.
            $lastFrozenDay = Membership::today()->subDay();
            $keptDays = $freeze->starts_on->gt($lastFrozenDay) ? 0 : (int) $freeze->starts_on->diffInDays($lastFrozenDay) + 1;
            $givenBack = $freeze->days - $keptDays;

            if ($keptDays === 0) {
                $freeze->delete();
            } else {
                $freeze->update(['days' => $keptDays, 'ends_on' => $lastFrozenDay]);
            }

            $membership->update(['ends_on' => $membership->ends_on->copy()->subDays($givenBack)]);

            Audit::record('membership.freeze_released', $membership, "Freeze on membership #{$membership->id} ended early: {$givenBack} days taken off, now ends {$membership->ends_on->format('d M Y')}", [], $staff->id);
        });
    }
}

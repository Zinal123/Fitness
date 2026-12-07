<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\ClassSession;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\Chart;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The numbers behind Reports for a date range: money received, memberships, visits and classes,
 * each compared with the period of the same length just before it.
 */
class ReportService
{
    /** Longest range a report covers. */
    public const MAX_DAYS = 366;

    /** Ranges longer than this are summed per month instead of per day so the charts stay readable. */
    public const DAILY_UP_TO_DAYS = 62;

    /**
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $days = (int) $from->diffInDays($to->copy()->startOfDay()) + 1;

        $prevTo = $from->copy()->subSecond();
        $prevFrom = $from->copy()->subDays($days)->startOfDay();

        $monthly = $days > self::DAILY_UP_TO_DAYS;

        return [
            'from' => $from,
            'to' => $to,
            'days' => $days,
            'monthly' => $monthly,
            'revenue' => $this->revenue($from, $to, $prevFrom, $prevTo, $monthly),
            'memberships' => $this->memberships($from, $to, $prevFrom, $prevTo),
            'attendance' => $this->attendance($from, $to, $prevFrom, $prevTo, $days, $monthly),
            'classes' => $this->classes($from, $to),
        ];
    }

    /** @return array<string, mixed> */
    private function revenue(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo, bool $monthly): array
    {
        $payments = Payment::paid()->whereBetween('paid_at', [$from, $to])->get(['paid_at', 'amount', 'method']);
        $total = (float) $payments->sum('amount');
        $previous = (float) Payment::paid()->whereBetween('paid_at', [$prevFrom, $prevTo])->sum('amount');

        $buckets = $this->buckets($from, $to, $monthly);

        foreach ($payments as $p) {
            $key = $p->paid_at->format($monthly ? 'Y-m' : 'Y-m-d');
            $buckets[$key]['value'] += (float) $p->amount;
        }

        $series = collect($buckets)->map(fn ($b) => $b + [
            'text' => Money::format($b['value']),
            'short' => config('gym.currency').Chart::compact($b['value']),
        ])->values()->all();

        $byMethod = $payments->groupBy('method')
            ->map(fn (Collection $rows, $method) => [
                'label' => Payment::METHODS[$method] ?? ucfirst(str_replace('_', ' ', (string) $method)),
                'value' => (float) $rows->sum('amount'),
                'text' => Money::format($rows->sum('amount')).' · '.$rows->count().' '.str('payment')->plural($rows->count()),
            ])
            ->sortByDesc('value')->values()->all();

        // Refunds count on the day they were paid back, so a past month's income is never rewritten.
        $refunded = (float) Refund::whereBetween('refunded_at', [$from, $to])->sum('amount');

        return [
            'total' => $total,
            'refunded' => $refunded,
            'net' => $total - $refunded,
            'previous' => $previous,
            'delta' => $this->delta($total, $previous),
            'count' => $payments->count(),
            'average' => $payments->count() ? $total / $payments->count() : 0.0,
            'series' => $series,
            'byMethod' => $byMethod,
        ];
    }

    /** @return array<string, mixed> */
    private function memberships(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $sold = Membership::notCancelled()->whereBetween('created_at', [$from, $to])->with('plan:id,name')->get(['id', 'plan_id']);
        $previousSold = Membership::notCancelled()->whereBetween('created_at', [$prevFrom, $prevTo])->count();

        $newMembers = User::role(RoleName::Customer->value)->whereBetween('created_at', [$from, $to])->count();
        $previousMembers = User::role(RoleName::Customer->value)->whereBetween('created_at', [$prevFrom, $prevTo])->count();

        return [
            'sold' => $sold->count(),
            'soldDelta' => $this->delta($sold->count(), $previousSold),
            'byPlan' => $sold->groupBy(fn ($m) => $m->plan?->name ?? 'Deleted plan')
                ->map(fn (Collection $rows, $name) => ['label' => $name, 'value' => $rows->count(), 'text' => (string) $rows->count()])
                ->sortByDesc('value')->values()->all(),
            'newMembers' => $newMembers,
            'newMembersDelta' => $this->delta($newMembers, $previousMembers),
            // Where things stand right now, whatever the range.
            'active' => Membership::active()->count(),
            'expiring' => Membership::expiringWithin(7)->count(),
            'frozen' => Membership::frozen()->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function attendance(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo, int $days, bool $monthly): array
    {
        $visits = Attendance::whereBetween('checked_in_at', [$from, $to])->get(['customer_id', 'checked_in_at']);
        $previous = Attendance::whereBetween('checked_in_at', [$prevFrom, $prevTo])->count();

        $buckets = $this->buckets($from, $to, $monthly);
        $weekdays = array_fill(1, 7, 0);
        $hours = array_fill(5, 19, 0); // 05:00 to 23:00

        foreach ($visits as $v) {
            $at = $v->checked_in_at;
            $buckets[$at->format($monthly ? 'Y-m' : 'Y-m-d')]['value']++;
            $weekdays[$at->dayOfWeekIso]++;
            $hours[min(23, max(5, $at->hour))]++;
        }

        $number = fn (int $n) => number_format($n).' '.str('visit')->plural($n);

        return [
            'total' => $visits->count(),
            'previous' => $previous,
            'delta' => $this->delta($visits->count(), $previous),
            'members' => $visits->pluck('customer_id')->unique()->count(),
            'perDay' => round($visits->count() / max(1, $days), 1),
            'series' => collect($buckets)->map(fn ($b) => $b + ['text' => $number((int) $b['value']), 'short' => (string) (int) $b['value']])->values()->all(),
            'weekdays' => collect($weekdays)->map(fn ($n, $d) => [
                'label' => Carbon::now()->startOfWeek()->addDays($d - 1)->format('l'),
                'axis' => Carbon::now()->startOfWeek()->addDays($d - 1)->format('D'),
                'value' => $n, 'text' => $number($n), 'short' => (string) $n,
            ])->values()->all(),
            'hours' => collect($hours)->map(fn ($n, $h) => [
                'label' => sprintf('%02d:00 to %02d:59', $h, $h),
                'axis' => (string) $h,
                'value' => $n, 'text' => $number($n), 'short' => (string) $n,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function classes(Carbon $from, Carbon $to): array
    {
        $sessions = ClassSession::notCancelled()->whereBetween('starts_at', [$from, $to])->with('gymClass:id,name,capacity')->get();
        $ids = $sessions->pluck('id');

        $bookings = $ids->isEmpty() ? collect() : ClassBooking::whereIn('class_session_id', $ids)->get(['class_session_id', 'status', 'late_cancel']);
        $filled = $bookings->whereIn('status', ClassBooking::HOLDING);
        $seats = $sessions->sum(fn (ClassSession $s) => $s->seats);

        $perClass = $sessions->groupBy('gym_class_id')->map(function (Collection $rows) use ($bookings) {
            $mine = $bookings->whereIn('class_session_id', $rows->pluck('id'));

            return [
                'name' => $rows->first()->gymClass->name,
                'sessions' => $rows->count(),
                'booked' => $mine->whereIn('status', ClassBooking::HOLDING)->count(),
                'attended' => $mine->where('status', ClassBooking::ATTENDED)->count(),
                'seats' => $rows->sum(fn (ClassSession $s) => $s->seats),
            ];
        })->sortByDesc('booked')->values()->all();

        return [
            'sessions' => $sessions->count(),
            'booked' => $filled->count(),
            'attended' => $bookings->where('status', ClassBooking::ATTENDED)->count(),
            'noShows' => $bookings->where('status', ClassBooking::NO_SHOW)->count(),
            'lateCancels' => ClassBooking::where('late_cancel', true)->whereIn('class_session_id', ClassSession::whereBetween('starts_at', [$from, $to])->select('id'))->count(),
            'fillRate' => $seats > 0 ? (int) round($filled->count() / $seats * 100) : null,
            'perClass' => $perClass,
        ];
    }

    /**
     * Empty buckets for every day (or month) in the range, so quiet days show as zero rather than vanishing.
     *
     * @return array<string, array{label: string, axis: string, value: float|int}>
     */
    private function buckets(Carbon $from, Carbon $to, bool $monthly): array
    {
        $out = [];

        if ($monthly) {
            for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonthNoOverflow()) {
                $out[$m->format('Y-m')] = ['label' => $m->format('F Y'), 'axis' => $m->format("M 'y"), 'value' => 0];
            }

            return $out;
        }

        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $out[$d->format('Y-m-d')] = ['label' => $d->format('D, d M Y'), 'axis' => $d->format('d M'), 'value' => 0];
        }

        return $out;
    }

    /** Percentage change against the previous period; null when there is nothing to compare with. */
    private function delta(float|int $current, float|int $previous): ?float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null;
    }
}

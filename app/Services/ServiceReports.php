<?php

namespace App\Services;

use App\Models\Broadcast;
use App\Models\ClientMessage;
use App\Models\FeedbackReply;
use App\Models\FeedbackTicket;
use App\Models\Payment;
use App\Models\Penalty;
use App\Models\PromoRedemption;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * The reports about how the gym looks after its members, next to the business numbers in ReportService:
 * promo codes, sign-up approvals, penalties, feedback and announcements.
 *
 * Every section answers with the same shape so one view (and one CSV download) can show any of them:
 *   cards   - the headline numbers: [label, value, hint]
 *   title   - what the table lists
 *   headers - table column names
 *   rows    - every row of the table, as plain text (the page shows the first few, the CSV all of them)
 *   bars    - optional: label / value / text for a bar list
 *
 * Nothing the members or staff wrote (penalty reasons, feedback texts, replies) ever goes into a report, only counts and times.
 */
class ServiceReports
{
    /** @var array<string, string> section key => tab name */
    public const SECTIONS = [
        'promo' => 'Promo codes',
        'approvals' => 'Sign-up approvals',
        'penalties' => 'Penalties',
        'feedback' => 'Feedback',
        'announcements' => 'Announcements',
    ];

    /** @return array{cards: array<int, array{0: string, 1: string, 2: ?string}>, title: string, headers: array<int, string>, rows: array<int, array<int, string>>, bars: array<int, array<string, mixed>>, note: ?string} */
    public function build(string $section, Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        return match ($section) {
            'promo' => $this->promo($from, $to),
            'approvals' => $this->approvals($from, $to),
            'penalties' => $this->penalties($from, $to),
            'feedback' => $this->feedback($from, $to),
            'announcements' => $this->announcements($from, $to),
            default => throw new \InvalidArgumentException("Unknown report {$section}"),
        };
    }

    // ---- promo codes -------------------------------------------------------------------------------------------

    private function promo(Carbon $from, Carbon $to): array
    {
        $uses = PromoRedemption::query()->whereBetween('created_at', [$from, $to])->with('promoCode:id,code,description')->get();
        $paid = Payment::paid()->whereIn('id', $uses->pluck('payment_id')->filter()->unique())->pluck('amount', 'id');

        $perCode = $uses->groupBy('promo_code_id')->map(function ($rows) use ($paid) {
            $code = $rows->first()->promoCode;

            return [
                'code' => $code?->code ?? 'Deleted code',
                'uses' => $rows->count(),
                'members' => $rows->pluck('customer_id')->unique()->count(),
                'discount' => (float) $rows->sum('discount_amount'),
                'received' => (float) $rows->pluck('payment_id')->filter()->sum(fn ($id) => (float) ($paid[$id] ?? 0)),
            ];
        })->sortByDesc('uses')->values();

        $discount = (float) $uses->sum('discount_amount');
        $received = (float) $perCode->sum('received');

        return [
            'cards' => [
                ['Times used', (string) $uses->count(), $perCode->count().' '.str('code')->plural($perCode->count())],
                ['Discount given', Money::format($discount), $uses->count() ? 'about '.Money::format(round($discount / $uses->count())).' each' : null],
                ['Money received from these', Money::format($received), 'after the discount'],
                ['Members who used a code', (string) $uses->pluck('customer_id')->unique()->count(), null],
            ],
            'title' => 'Each code in this period',
            'headers' => ['Code', 'Times used', 'Members', 'Discount given', 'Money received'],
            'rows' => $perCode->map(fn ($r) => [$r['code'], (string) $r['uses'], (string) $r['members'], Money::format($r['discount']), Money::format($r['received'])])->all(),
            'bars' => $perCode->take(8)->map(fn ($r) => ['label' => $r['code'], 'value' => $r['uses'], 'text' => $r['uses'].' '.str('use')->plural($r['uses'])])->all(),
            'note' => null,
        ];
    }

    // ---- sign-up approvals --------------------------------------------------------------------------------------

    private function approvals(Carbon $from, Carbon $to): array
    {
        $decided = User::query()->with('kycReviewer:id,name')
            ->whereIn('kyc_status', ['approved', 'rejected'])->whereNotNull('kyc_submitted_at')
            ->whereBetween('kyc_reviewed_at', [$from, $to])->orderBy('kyc_reviewed_at')->get();

        $waits = $decided->map(fn (User $u) => max(0, (int) $u->kyc_submitted_at->diffInMinutes($u->kyc_reviewed_at)));
        $pending = User::query()->where('kyc_status', 'pending')->whereNotNull('kyc_submitted_at');
        $oldest = (clone $pending)->min('kyc_submitted_at');

        return [
            'cards' => [
                ['Decided', (string) $decided->count(), $decided->where('kyc_status', 'approved')->count().' approved, '.$decided->where('kyc_status', 'rejected')->count().' rejected'],
                ['Average wait', $waits->isNotEmpty() ? $this->duration((int) round($waits->avg())) : '-', 'from sign-up to decision'],
                ['Longest wait', $waits->isNotEmpty() ? $this->duration((int) $waits->max()) : '-', null],
                ['Waiting for a decision now', (string) (clone $pending)->count(), $oldest ? 'oldest for '.$this->duration((int) Carbon::parse($oldest)->diffInMinutes(now())) : null],
            ],
            'title' => 'Decisions in this period',
            'headers' => ['Member', 'Signed up (or sent again)', 'Decided', 'Waited', 'Decision', 'Decided by'],
            'rows' => $decided->map(fn (User $u, int $i) => [
                $u->name, $u->kyc_submitted_at->format('d M Y H:i'), $u->kyc_reviewed_at->format('d M Y H:i'), $this->duration($waits[$i]),
                ucfirst($u->kyc_status), $u->kycReviewer?->name ?? 'a former staff member',
            ])->all(),
            'bars' => [],
            'note' => 'A member who fixes their details and sends them again starts a new wait.',
        ];
    }

    // ---- penalties ---------------------------------------------------------------------------------------------

    private function penalties(Carbon $from, Carbon $to): array
    {
        $issued = Penalty::query()->whereBetween('created_at', [$from, $to])->get(['rule_title', 'amount', 'status', 'created_at', 'acknowledged_at']);
        $fines = fn ($rows) => (float) $rows->where('status', '!=', Penalty::WAIVED)->sum('amount');
        $acknowledged = $issued->where('status', Penalty::ACKNOWLEDGED)->filter(fn ($p) => $p->acknowledged_at);
        $minutes = $acknowledged->map(fn ($p) => max(0, (int) $p->created_at->diffInMinutes($p->acknowledged_at)));

        $perRule = $issued->groupBy(fn ($p) => $p->rule_title ?: 'No rule chosen')->map(fn ($rows, $title) => [
            'title' => $title,
            'issued' => $rows->count(),
            'acknowledged' => $rows->where('status', Penalty::ACKNOWLEDGED)->count(),
            'waived' => $rows->where('status', Penalty::WAIVED)->count(),
            'fines' => $fines($rows),
        ])->sortByDesc('issued')->values();

        return [
            'cards' => [
                ['Penalties issued', (string) $issued->count(), $issued->where('status', Penalty::WAIVED)->count().' waived'],
                ['Fines (not waived)', Money::format($fines($issued)), 'recorded, paid at the desk'],
                ['Average time to acknowledge', $minutes->isNotEmpty() ? $this->duration((int) round($minutes->avg())) : '-', $acknowledged->count().' acknowledged'],
                ['Waiting for the member now', (string) Penalty::awaitingMember()->count(), 'whenever they were issued'],
            ],
            'title' => 'By rule',
            'headers' => ['Rule', 'Issued', 'Acknowledged', 'Waived', 'Fines (not waived)'],
            'rows' => $perRule->map(fn ($r) => [$r['title'], (string) $r['issued'], (string) $r['acknowledged'], (string) $r['waived'], Money::format($r['fines'])])->all(),
            'bars' => $perRule->take(8)->map(fn ($r) => ['label' => $r['title'], 'value' => $r['issued'], 'text' => (string) $r['issued']])->all(),
            'note' => 'The reasons stay on the member\'s page: they are never put in a report.',
        ];
    }

    // ---- feedback ----------------------------------------------------------------------------------------------

    private function feedback(Carbon $from, Carbon $to): array
    {
        $tickets = FeedbackTicket::query()->whereBetween('created_at', [$from, $to])->get(['id', 'kind', 'status', 'created_at', 'resolved_at']);
        $first = $tickets->isEmpty() ? collect() : FeedbackReply::query()->whereIn('ticket_id', $tickets->pluck('id'))->where('from_staff', true)
            ->selectRaw('ticket_id, min(created_at) as first_at')->groupBy('ticket_id')->pluck('first_at', 'ticket_id');

        $replyMinutes = fn ($rows) => $rows->filter(fn ($t) => isset($first[$t->id]))->map(fn ($t) => max(0, (int) $t->created_at->diffInMinutes(Carbon::parse($first[$t->id]))));
        $solveMinutes = fn ($rows) => $rows->filter(fn ($t) => $t->resolved_at)->map(fn ($t) => max(0, (int) $t->created_at->diffInMinutes($t->resolved_at)));
        $avg = fn ($m) => $m->isNotEmpty() ? $this->duration((int) round($m->avg())) : '-';

        $waiting = FeedbackTicket::awaitingStaff();
        $oldest = (clone $waiting)->min('last_reply_at');

        $rows = collect(FeedbackTicket::KINDS)->map(function ($label, $kind) use ($tickets, $first, $replyMinutes, $solveMinutes, $avg) {
            $mine = $tickets->where('kind', $kind);

            return [
                $label, (string) $mine->count(), (string) $mine->filter(fn ($t) => isset($first[$t->id]))->count(),
                (string) $mine->whereIn('status', [FeedbackTicket::RESOLVED, FeedbackTicket::CLOSED])->count(),
                $avg($replyMinutes($mine)), $avg($solveMinutes($mine)),
            ];
        })->values();

        return [
            'cards' => [
                ['Received', (string) $tickets->count(), $tickets->where('kind', 'complaint')->count().' complaints'],
                ['Average time to a first reply', $avg($replyMinutes($tickets)), 'from when it was sent'],
                ['Average time to resolve', $avg($solveMinutes($tickets)), $tickets->filter(fn ($t) => $t->resolved_at)->count().' resolved or closed'],
                ['Waiting for us now', (string) (clone $waiting)->count(), $oldest ? 'the oldest for '.$this->duration((int) Carbon::parse($oldest)->diffInMinutes(now())) : null],
            ],
            'title' => 'By type (items sent in this period)',
            'headers' => ['Type', 'Received', 'Replied to', 'Resolved or closed', 'Avg first reply', 'Avg time to resolve'],
            'rows' => $rows->all(),
            'bars' => [],
            'note' => 'Only counts and times are shown. What members wrote is never put in a report.',
        ];
    }

    // ---- announcements -----------------------------------------------------------------------------------------

    private function announcements(Carbon $from, Carbon $to): array
    {
        $sent = Broadcast::query()->withDeliveryCounts()->where('status', 'sent')->whereBetween('sent_at', [$from, $to])->orderBy('sent_at')->get();
        $recipients = (int) $sent->sum('recipients_count');
        $read = (int) $sent->sum('read_count');
        $percent = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100).'%' : '-';
        $personal = ClientMessage::query()->whereNull('broadcast_id')->whereBetween('created_at', [$from, $to])->count();

        return [
            'cards' => [
                ['Announcements sent', (string) $sent->count(), null],
                ['Messages delivered', number_format($recipients), 'to members\' inboxes'],
                ['Emailed', number_format((int) $sent->sum('emailed_count')), null],
                ['Read so far', $percent($read, $recipients), number_format($read).' of '.number_format($recipients)],
                ['Personal messages from trainers', (string) $personal, 'one to one'],
            ],
            'title' => 'Each announcement',
            'headers' => ['Sent', 'Title', 'Who', 'Delivered', 'Emailed', 'Read'],
            'rows' => $sent->map(fn (Broadcast $b) => [
                $b->sent_at->format('d M Y H:i'), $b->title, BroadcastService::AUDIENCES[$b->audience] ?? $b->audience,
                (string) $b->recipients_count, (string) $b->emailed_count, $percent((int) $b->read_count, (int) $b->recipients_count),
            ])->all(),
            'bars' => [],
            'note' => null,
        ];
    }

    /** "45 min", "5 h 20 min" or "3 d 4 h": a time span a person can read at a glance. */
    public function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }

        if ($minutes < 48 * 60) {
            return intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' min' : '');
        }

        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);

        return $days.' d'.($hours ? ' '.$hours.' h' : '');
    }
}

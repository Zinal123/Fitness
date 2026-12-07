<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\GymSettings;
use App\Services\ReportService;
use App\Services\ServiceReports;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Business reports for the owner: revenue, memberships, visits and classes over a date range.
 * Permission (reports.view) is set on the routes.
 */
class ReportController extends Controller
{
    public const PRESETS = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', 'month' => 'This month', '365' => 'Last 12 months'];

    public function index(Request $request, ReportService $reports): View
    {
        [$from, $to, $preset] = $this->range($request);

        return view('admin.reports.index', [
            'report' => $reports->build($from, $to),
            'presets' => self::PRESETS,
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** Promo codes, sign-up approvals, penalties, feedback or announcements over the chosen range (the route sets which). */
    public function section(Request $request, ServiceReports $service, string $section): View
    {
        abort_unless(isset(ServiceReports::SECTIONS[$section]), 404);

        [$from, $to, $preset] = $this->range($request);

        return view('admin.reports.section', [
            'section' => $section,
            'name' => ServiceReports::SECTIONS[$section],
            'data' => $service->build($section, $from, $to),
            'presets' => self::PRESETS,
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'limit' => 50,
        ]);
    }

    /** All rows of one of those reports, for a spreadsheet. */
    public function sectionCsv(Request $request, ServiceReports $service, string $section): StreamedResponse
    {
        abort_unless(isset(ServiceReports::SECTIONS[$section]), 404);

        [$from, $to] = $this->range($request);
        $data = $service->build($section, $from, $to);

        Audit::record('report.export', null, "Exported the {$section} report {$from->toDateString()} to {$to->toDateString()} as CSV");

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $data['headers']);

            foreach ($data['rows'] as $row) {
                fputcsv($out, array_map(self::safe(...), $row));
            }

            fclose($out);
        }, "{$section}-{$from->toDateString()}-to-{$to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Switch the Monday-morning summary email on or off. */
    public function weeklyEmail(Request $request, GymSettings $settings): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        $settings->setMany(['reports.weekly_email' => (bool) $data['enabled']]);

        Audit::record('report.weekly_email', null, $data['enabled'] ? 'The weekly report email was switched on' : 'The weekly report email was switched off');

        return back()->with('success', $data['enabled'] ? 'The weekly report will be emailed on Monday mornings to everyone who can see reports.' : 'The weekly report email is off.');
    }

    /** Every payment received in the range, one row each, plus the refunds made in it as negative rows, for the accountant. */
    public function paymentsCsv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);

        $payments = Payment::paid()->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with(['customer', 'plan'])->orderBy('paid_at')->orderBy('id');

        $refunds = Refund::whereBetween('refunded_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with(['customer', 'payment.plan'])->orderBy('refunded_at')->orderBy('id');

        Audit::record('report.export', null, "Exported payments {$from->toDateString()} to {$to->toDateString()} as CSV");

        $name = "payments-{$from->toDateString()}-to-{$to->toDateString()}.csv";

        return response()->streamDownload(function () use ($payments, $refunds) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names in any script correctly
            fputcsv($out, ['Receipt', 'Paid on', 'Customer', 'Email', 'Plan', 'Method', 'Amount', 'Type']);

            foreach ($payments->cursor() as $p) {
                fputcsv($out, array_map(self::safe(...), [
                    $p->receipt_number,
                    $p->paid_at->format('Y-m-d H:i'),
                    $p->customer?->name,
                    $p->customer?->email,
                    $p->plan?->name,
                    $p->method_label,
                    number_format((float) $p->amount, 2, '.', ''),
                    'Payment',
                ]));
            }

            // Money paid back in the same range, as negative rows, so the column adds up to what was kept.
            foreach ($refunds->cursor() as $r) {
                fputcsv($out, array_map(self::safe(...), [
                    $r->payment?->receipt_number,
                    $r->refunded_at->format('Y-m-d H:i'),
                    $r->customer?->name,
                    $r->customer?->email,
                    $r->payment?->plan?->name,
                    $r->isGateway() ? 'Razorpay' : (Payment::METHODS[$r->method] ?? $r->method),
                    '-'.number_format((float) $r->amount, 2, '.', ''),
                    'Refund',
                ]));
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The chosen range: a preset (default last 30 days) or custom from/to dates.
     *
     * @return array{0: Carbon, 1: Carbon, 2: ?string}
     */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'preset' => ['nullable', 'in:'.implode(',', array_keys(self::PRESETS))],
            'from' => ['nullable', 'date', 'required_with:to'],
            'to' => ['nullable', 'date', 'required_with:from', 'after_or_equal:from'],
        ]);

        $today = now()->startOfDay();

        if (! empty($data['from']) && ! empty($data['to'])) {
            $from = Carbon::parse($data['from'])->startOfDay();
            $to = Carbon::parse($data['to'])->endOfDay();

            if ($from->diffInDays($to) >= ReportService::MAX_DAYS) {
                $from = $to->copy()->startOfDay()->subDays(ReportService::MAX_DAYS - 1);
            }

            return [$from, $to, null];
        }

        $preset = $data['preset'] ?? '30';
        $from = $preset === 'month' ? $today->copy()->startOfMonth() : $today->copy()->subDays((int) $preset - 1);

        return [$from, $today->copy()->endOfDay(), $preset];
    }

    /** A spreadsheet treats a cell starting with = + - @ as a formula, so defuse those. */
    private static function safe(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && str_contains('=+-@', $text[0]) && ! is_numeric($text) ? "'".$text : $text;
    }
}

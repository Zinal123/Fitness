<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\BodyMeasurement;
use App\Models\FitnessProfile;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Support\Chart;
use Illuminate\Support\Carbon;

/**
 * Customer progress tracking (weight and measurements) and the admin reports page.
 */
class ProgressAndReportsTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Monday 19 Oct 2026, 10:00.
        Carbon::setTestNow(Carbon::parse('2026-10-19 10:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function log(User $customer, string $date, array $values = ['weight_kg' => 80]): BodyMeasurement
    {
        return BodyMeasurement::create(['customer_id' => $customer->id, 'measured_on' => $date] + $values);
    }

    private function payment(User $customer, float $amount, string $paidAt, string $method = 'cash', ?string $receipt = null): Payment
    {
        return Payment::create([
            'customer_id' => $customer->id, 'amount' => $amount, 'method' => $method, 'status' => Payment::STATUS_PAID,
            'description' => 'Test', 'paid_at' => Carbon::parse($paidAt, config('app.timezone')), 'receipt_number' => $receipt,
        ]);
    }

    // ---- progress: access -------------------------------------------------

    public function test_only_customers_reach_the_progress_pages(): void
    {
        $this->get(route('my-progress'))->assertRedirect(route('login'));

        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('my-progress'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('my-progress'))->assertForbidden();
        $this->actingAs($this->customer())->get(route('my-progress'))->assertOk()->assertSee('Log measurements')->assertSee('No weight logged yet');
    }

    // ---- progress: logging ------------------------------------------------

    public function test_a_customer_logs_measurements_and_sees_them_in_the_history(): void
    {
        $me = $this->customer();
        $this->actingAs($me);

        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => '78.5', 'waist_cm' => '84', 'notes' => 'Morning'])
            ->assertRedirect(route('my-progress'))->assertSessionHas('success');

        $entry = BodyMeasurement::first();
        $this->assertSame($me->id, $entry->customer_id);
        $this->assertSame(78.5, $entry->weight_kg);
        $this->assertSame(84.0, $entry->waist_cm);
        $this->assertNull($entry->chest_cm);

        $this->get(route('my-progress'))->assertOk()->assertSee('78.5 kg')->assertSee('19 Oct 2026')->assertSee('84 cm');
    }

    public function test_logging_the_same_day_again_replaces_the_entry(): void
    {
        $me = $this->customer();
        $this->actingAs($me);

        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => 80, 'waist_cm' => 90]);
        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => 79.4]);

        $this->assertSame(1, BodyMeasurement::count());
        $this->assertSame(79.4, BodyMeasurement::first()->weight_kg);
        $this->assertNull(BodyMeasurement::first()->waist_cm);
    }

    public function test_the_form_is_validated(): void
    {
        $this->actingAs($this->customer());

        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19'])->assertSessionHasErrors('weight_kg');
        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => 5])->assertSessionHasErrors('weight_kg');
        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => 800])->assertSessionHasErrors('weight_kg');
        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => 70.55])->assertSessionHasErrors('weight_kg');
        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => 'abc'])->assertSessionHasErrors('weight_kg');
        $this->post(route('my-progress.store'), ['measured_on' => '2026-10-25', 'weight_kg' => 70])->assertSessionHasErrors('measured_on');
        $this->post(route('my-progress.store'), ['measured_on' => '2019-01-01', 'weight_kg' => 70])->assertSessionHasErrors('measured_on');
        $this->post(route('my-progress.store'), ['weight_kg' => 70])->assertSessionHasErrors('measured_on');

        $this->assertSame(0, BodyMeasurement::count());
    }

    public function test_a_customer_only_sees_and_deletes_their_own_entries(): void
    {
        $me = $this->customer();
        $other = $this->customer();
        $mine = $this->log($me, '2026-10-01', ['weight_kg' => 71.3]);
        $theirs = $this->log($other, '2026-10-01', ['weight_kg' => 99.9]);

        $this->actingAs($me)->get(route('my-progress'))->assertSee('71.3 kg')->assertDontSee('99.9');
        $this->delete(route('my-progress.destroy', $theirs))->assertNotFound();
        $this->assertNotNull($theirs->fresh());

        $this->delete(route('my-progress.destroy', $mine))->assertSessionHas('success');
        $this->assertNull(BodyMeasurement::find($mine->id));
    }

    public function test_the_audit_log_never_records_the_figures(): void
    {
        $this->actingAs($this->customer())->post(route('my-progress.store'), ['measured_on' => '2026-10-19', 'weight_kg' => 78.5]);

        $log = AuditLog::where('action', 'bodymeasurement.created')->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertStringNotContainsString('78.5', json_encode($log->changes).$log->description);
    }

    // ---- progress: chart --------------------------------------------------

    public function test_the_page_draws_a_chart_with_a_table_twin_and_a_change_since_the_first_entry(): void
    {
        $me = $this->customer();
        $this->log($me, '2026-08-01', ['weight_kg' => 82, 'waist_cm' => 96]);
        $this->log($me, '2026-09-10', ['weight_kg' => 80.5, 'waist_cm' => 94]);
        $this->log($me, '2026-10-15', ['weight_kg' => 78.5]);

        $this->actingAs($me)->get(route('my-progress'))
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('<polyline', false)
            ->assertSee('View as table')
            ->assertSee('-3.5 kg')   // 78.5 - 82
            ->assertSee('78.5 kg');

        // Another measurement has its own series and change.
        $this->get(route('my-progress', ['metric' => 'waist_cm']))->assertOk()->assertSee('-2 cm')->assertSee('94 cm');

        // An unknown measurement falls back to weight instead of failing.
        $this->get(route('my-progress', ['metric' => 'nonsense']))->assertOk()->assertSee('Weight over time');
    }

    public function test_a_single_entry_still_renders_without_a_change(): void
    {
        $me = $this->customer();
        $this->log($me, '2026-10-15', ['weight_kg' => 78.5]);

        $this->actingAs($me)->get(route('my-progress'))->assertOk()->assertSee('<circle', false)->assertSee('Log at least two entries');
    }

    public function test_the_target_weight_from_the_fitness_profile_is_drawn_as_a_reference_line(): void
    {
        $me = $this->customer();
        $profile = FitnessProfile::forceCreate(['user_id' => $me->id, 'target_weight_kg' => 76]);
        $this->log($me, '2026-09-10', ['weight_kg' => 80]);
        $this->log($me, '2026-10-15', ['weight_kg' => 78]);

        // Near the data: drawn on the chart, and described in words.
        $this->actingAs($me)->get(route('my-progress'))->assertOk()
            ->assertSee('>Target 76 kg<', false)
            ->assertSee('Your target is 76 kg')->assertSee('2 kg above it right now');

        // Far from the data: not drawn (it would flatten the real trend), but still described in words.
        $profile->update(['target_weight_kg' => 60]);
        $this->actingAs($me->fresh())->get(route('my-progress'))->assertOk()
            ->assertDontSee('>Target 60 kg<', false)
            ->assertSee('Your target is 60 kg')->assertSee('18 kg above it right now');
    }

    public function test_the_dashboard_shows_a_progress_card_to_customers_only(): void
    {
        $me = $this->customer();

        $this->actingAs($me)->get(route('dashboard'))->assertOk()->assertSee('My progress')->assertSee('Log your weight');

        $this->log($me, '2026-09-10', ['weight_kg' => 80]);
        $this->log($me, '2026-10-15', ['weight_kg' => 78.5]);

        $this->get(route('dashboard'))->assertOk()->assertSee('78.5 kg')->assertSee('-1.5 kg since you started');

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->assertDontSee('Log your weight');
    }

    // ---- chart helper -----------------------------------------------------

    public function test_chart_axis_uses_clean_round_numbers(): void
    {
        $bars = Chart::axis(0, 3450, true);
        $this->assertSame(0.0, $bars['min']);
        $this->assertGreaterThanOrEqual(3450, $bars['max']);
        $this->assertSame([0.0, 1000.0, 2000.0, 3000.0, 4000.0], $bars['ticks']);

        $line = Chart::axis(78.5, 82, false);
        $this->assertLessThan(78.5, $line['min']);
        $this->assertGreaterThan(82, $line['max']);
        $this->assertSame(0.0, fmod($line['min'], $line['step']));

        // A flat series still gets a usable range.
        $flat = Chart::axis(80, 80, false);
        $this->assertLessThan(80, $flat['min']);
        $this->assertGreaterThan(80, $flat['max']);

        // Zero data does not loop forever or divide by zero.
        $this->assertNotEmpty(Chart::axis(0, 0, true)['ticks']);
    }

    public function test_chart_numbers_are_compact(): void
    {
        $this->assertSame('0', Chart::compact(0));
        $this->assertSame('950', Chart::compact(950));
        $this->assertSame('1.5K', Chart::compact(1500));
        $this->assertSame('50K', Chart::compact(50000));
        $this->assertSame('1.2L', Chart::compact(120000));
        $this->assertSame('2Cr', Chart::compact(20000000));
    }

    public function test_columns_have_rounded_tops_and_square_feet(): void
    {
        $path = Chart::columnPath(10, 20, 100, 200);

        $this->assertStringStartsWith('M10.0,200.0 V', $path);
        $this->assertStringContainsString('Q10.0,100.0', $path);   // rounded top-left
        $this->assertStringEndsWith('V200.0 Z', $path);            // straight down to the baseline
        $this->assertStringNotContainsString('NaN', Chart::columnPath(0, 3, 1, 50));
    }

    // ---- reports: access --------------------------------------------------

    public function test_only_admins_reach_reports(): void
    {
        $this->get(route('admin.reports.index'))->assertRedirect(route('login'));

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user);
            $this->get(route('admin.reports.index'))->assertForbidden();
            $this->get(route('admin.reports.payments-csv'))->assertForbidden();
        }

        $this->actingAs($this->admin())->get(route('admin.reports.index'))->assertOk()->assertSee('Money received')->assertSee('Last 30 days');
        $this->actingAs($this->superAdmin())->get(route('admin.reports.index'))->assertOk();
    }

    // ---- reports: numbers -------------------------------------------------

    public function test_reports_add_up_money_visits_and_memberships_for_the_range(): void
    {
        $a = $this->customer();
        $b = $this->customer();
        $plan = MembershipPlan::factory()->create(['name' => 'Gold Plan']);

        // In the last 30 days (20 Sep to 19 Oct): 3000 cash + 500 upi. Before it (21 Aug to 19 Sep): 1000.
        $this->payment($a, 3000, '2026-10-05 11:00', 'cash');
        $this->payment($b, 500, '2026-10-12 09:00', 'upi');
        $this->payment($a, 1000, '2026-09-01 09:00', 'cash');
        $this->payment($a, 9999, '2026-06-01 09:00', 'cash');                 // outside both periods
        Payment::create(['customer_id' => $a->id, 'amount' => 777, 'method' => 'online', 'status' => Payment::STATUS_FAILED, 'description' => 'x', 'paid_at' => null]);

        Membership::create(['customer_id' => $a->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-05', 'ends_on' => '2026-11-03', 'amount_paid' => 3000, 'payment_method' => 'cash'])
            ->forceFill(['created_at' => '2026-10-05 11:00'])->save();

        // Visits: Mon 12 Oct 07:10, Mon 12 Oct 18:30 (same person), Wed 14 Oct 07:45.
        Attendance::create(['customer_id' => $a->id, 'checked_in_at' => '2026-10-12 07:10']);
        Attendance::create(['customer_id' => $a->id, 'checked_in_at' => '2026-10-12 18:30']);
        Attendance::create(['customer_id' => $b->id, 'checked_in_at' => '2026-10-14 07:45']);

        $html = $this->actingAs($this->admin())->get(route('admin.reports.index', ['preset' => '30']))->assertOk();

        $html->assertSee('₹3,500')                       // received in range
            ->assertSee('Up 250%')                        // vs ₹1,000 before
            ->assertSee('2 payments')
            ->assertSee('Cash')->assertSee('UPI')
            ->assertDontSee('₹9,999')
            ->assertDontSee('₹777')
            ->assertSee('Gold Plan')
            ->assertSee('<svg', false)
            ->assertSee('View as table');

        $report = app(\App\Services\ReportService::class)->build(Carbon::parse('2026-09-20'), Carbon::parse('2026-10-19'));
        $this->assertSame(3500.0, $report['revenue']['total']);
        $this->assertSame(1000.0, $report['revenue']['previous']);
        $this->assertSame(250.0, $report['revenue']['delta']);
        $this->assertCount(30, $report['revenue']['series']);
        $this->assertSame(3, $report['attendance']['total']);
        $this->assertSame(2, $report['attendance']['members']);
        $this->assertSame(0.1, $report['attendance']['perDay']);
        $this->assertSame(2, $report['attendance']['weekdays'][0]['value']);   // Monday
        $this->assertSame(1, $report['attendance']['weekdays'][2]['value']);   // Wednesday
        $this->assertSame(2, collect($report['attendance']['hours'])->firstWhere('axis', '7')['value']);
        $this->assertSame(1, $report['memberships']['sold']);
        $this->assertSame('Gold Plan', $report['memberships']['byPlan'][0]['label']);
    }

    public function test_a_quiet_period_shows_friendly_empty_states(): void
    {
        $this->actingAs($this->admin())->get(route('admin.reports.index'))->assertOk()
            ->assertSee('No payments were received')
            ->assertSee('No visits were recorded')
            ->assertSee('No memberships were sold')
            ->assertSee('No classes were scheduled');
    }

    public function test_long_ranges_are_summed_per_month(): void
    {
        $a = $this->customer();
        $this->payment($a, 100, '2026-03-10 10:00');
        $this->payment($a, 200, '2026-03-20 10:00');
        $this->payment($a, 50, '2026-09-02 10:00');

        $report = app(\App\Services\ReportService::class)->build(Carbon::parse('2026-01-01'), Carbon::parse('2026-10-19'));

        $this->assertTrue($report['monthly']);
        $this->assertCount(10, $report['revenue']['series']);
        $this->assertSame(300.0, (float) collect($report['revenue']['series'])->firstWhere('label', 'March 2026')['value']);
        $this->assertSame(0.0, (float) collect($report['revenue']['series'])->firstWhere('label', 'April 2026')['value']);
    }

    public function test_the_date_range_is_validated_and_capped(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.reports.index', ['from' => '2026-10-10', 'to' => '2026-10-01']))->assertSessionHasErrors('to');
        $this->get(route('admin.reports.index', ['from' => '2026-10-10']))->assertSessionHasErrors('to');
        $this->get(route('admin.reports.index', ['preset' => '5']))->assertSessionHasErrors('preset');

        $this->get(route('admin.reports.index', ['from' => '2010-01-01', 'to' => '2026-10-19']))->assertOk();
        $report = app(\App\Services\ReportService::class);
        $this->assertLessThanOrEqual(366, $report->build(Carbon::parse('2025-10-20'), Carbon::parse('2026-10-19'))['days']);

        $this->get(route('admin.reports.index', ['preset' => 'month']))->assertOk()->assertSee('01 Oct 2026 to 19 Oct 2026');
    }

    // ---- reports: CSV -----------------------------------------------------

    public function test_the_payments_csv_lists_paid_payments_in_the_range_and_is_audited(): void
    {
        $evil = $this->customer(['name' => '=HYPERLINK("http://bad")']);
        $good = $this->customer(['name' => 'Asha Nair']);
        $this->payment($good, 1500, '2026-10-05 11:00', 'upi', 'RCPT-2026-000001');
        $this->payment($evil, 700, '2026-10-06 11:00', 'cash', 'RCPT-2026-000002');
        $this->payment($good, 400, '2026-06-06 11:00', 'cash', 'RCPT-2026-000003'); // out of range

        $response = $this->actingAs($this->admin())->get(route('admin.reports.payments-csv', ['from' => '2026-10-01', 'to' => '2026-10-19']));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Receipt,"Paid on",Customer,Email,Plan,Method,Amount', $csv);
        $this->assertStringContainsString('RCPT-2026-000001', $csv);
        $this->assertStringContainsString('1500.00', $csv);
        $this->assertStringContainsString('"\'=HYPERLINK', $csv);          // formula defused
        $this->assertStringNotContainsString('RCPT-2026-000003', $csv);

        $this->assertNotNull(AuditLog::where('action', 'report.export')->first());
    }
}

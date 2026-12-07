<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

/** Paying money back (A7): desk refunds, Razorpay refunds, limits, membership cancelling, receipts and reports. */
class RefundTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-17 10:00', config('app.timezone')));

        config([
            'services.razorpay.key_id' => 'rzp_test_abc',
            'services.razorpay.key_secret' => 'test_key_secret',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** A paid payment with the membership it bought. */
    private function sale(array $payment = [], ?User $customer = null): Payment
    {
        $customer ??= $this->customer();
        $plan = MembershipPlan::where('name', 'Monthly')->first()
            ?? MembershipPlan::factory()->create(['name' => 'Monthly', 'price' => 1500, 'duration_days' => 30]);

        $membership = Membership::create([
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'starts_on' => '2026-11-10',
            'ends_on' => '2026-12-09',
            'amount_paid' => 1500,
            'payment_method' => 'cash',
        ]);

        return Payment::create($payment + [
            'customer_id' => $customer->id,
            'membership_id' => $membership->id,
            'plan_id' => $plan->id,
            'amount' => 1500,
            'method' => 'cash',
            'status' => Payment::STATUS_PAID,
            'description' => 'Monthly membership',
            'receipt_number' => 'RCPT-2026-'.str_pad((string) (Payment::count() + 1), 6, '0', STR_PAD_LEFT),
            'paid_at' => '2026-11-10 09:00:00',
        ]);
    }

    private function onlineSale(): Payment
    {
        return $this->sale(['method' => 'online', 'gateway' => 'razorpay', 'gateway_payment_id' => 'pay_TEST1', 'gateway_order_id' => 'order_TEST1']);
    }

    private function refund(Payment $payment, array $data = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->admin())
            ->from(route('admin.payments.show', $payment))
            ->post(route('admin.payments.refunds.store', $payment), $data + ['amount' => '1500', 'method' => 'cash', 'reason' => 'Moved away']);
    }

    // ---- desk refunds ------------------------------------------------------------------------

    public function test_a_desk_payment_can_be_refunded_in_full_and_the_receipt_says_so(): void
    {
        $payment = $this->sale();

        $this->refund($payment)->assertRedirect(route('admin.payments.show', $payment))->assertSessionHas('success');

        $refund = Refund::firstOrFail();
        $this->assertSame('1500.00', $refund->amount);
        $this->assertSame('cash', $refund->method);
        $this->assertSame('Moved away', $refund->reason);
        $this->assertSame($payment->customer_id, $refund->customer_id);

        // The payment stays "paid" (it was income on its day); the refund sits beside it.
        $payment->refresh();
        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertSame('full', $payment->refund_state);
        $this->assertSame(0.0, $payment->refundable_amount);

        $this->get(route('admin.payments.show', $payment))
            ->assertOk()->assertSee('Refunded in full')->assertSee('Net received')->assertDontSee('Refund this payment');
    }

    public function test_a_refund_is_written_to_the_audit_log(): void
    {
        $this->refund($this->sale());

        $this->assertTrue(AuditLog::where('action', 'refund.created')->exists());
    }

    public function test_a_payment_can_be_refunded_in_parts_but_never_beyond_what_was_paid(): void
    {
        $payment = $this->sale();

        $this->refund($payment, ['amount' => '500'])->assertSessionHasNoErrors();
        $this->assertSame('partial', $payment->fresh()->refund_state);
        $this->assertSame(1000.0, $payment->fresh()->refundable_amount);

        $this->refund($payment, ['amount' => '1000.01'])->assertSessionHasErrors('refund');
        $this->assertSame(1, Refund::count());

        $this->refund($payment, ['amount' => '1000'])->assertSessionHasNoErrors();
        $this->assertSame('full', $payment->fresh()->refund_state);

        $this->refund($payment, ['amount' => '1'])->assertSessionHasErrors('refund');
        $this->assertSame(2, Refund::count());
    }

    public function test_the_amount_must_be_a_positive_number(): void
    {
        $payment = $this->sale();

        $this->refund($payment, ['amount' => '0'])->assertSessionHasErrors('amount');
        $this->refund($payment, ['amount' => '-5'])->assertSessionHasErrors('amount');
        $this->refund($payment, ['amount' => 'lots'])->assertSessionHasErrors('amount');
        $this->assertSame(0, Refund::count());
    }

    public function test_a_desk_refund_needs_a_method_and_a_reason(): void
    {
        $payment = $this->sale();

        $this->refund($payment, ['method' => ''])->assertSessionHasErrors('method');
        $this->refund($payment, ['method' => 'bitcoin'])->assertSessionHasErrors('method');
        $this->refund($payment, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(0, Refund::count());
    }

    public function test_the_membership_is_cancelled_only_when_asked(): void
    {
        $kept = $this->sale();
        $this->refund($kept, ['amount' => '100']);
        $this->assertNull($kept->membership->fresh()->cancelled_at);

        $ended = $this->sale();
        $this->refund($ended, ['cancel_membership' => '1']);

        $this->assertNotNull($ended->membership->fresh()->cancelled_at);
        $this->assertTrue(Refund::where('payment_id', $ended->id)->first()->membership_cancelled);
        $this->assertTrue(AuditLog::where('action', 'membership.cancelled')->exists());
    }

    public function test_a_payment_that_was_never_received_cannot_be_refunded(): void
    {
        $payment = $this->sale(['status' => Payment::STATUS_FAILED]);

        $this->refund($payment)->assertSessionHasErrors('refund');
        $this->assertSame(0, Refund::count());
    }

    // ---- online refunds ----------------------------------------------------------------------

    public function test_an_online_payment_is_refunded_through_razorpay_in_paise(): void
    {
        Http::fake(['api.razorpay.com/v1/payments/pay_TEST1/refund' => Http::response(['id' => 'rfnd_TEST1', 'status' => 'processed'])]);
        $payment = $this->onlineSale();

        // The method field is ignored for online payments: the money can only go back the way it came.
        $this->refund($payment, ['amount' => '250.50', 'method' => 'cash'])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.razorpay.com/v1/payments/pay_TEST1/refund' && $r['amount'] === 25050);

        $refund = Refund::firstOrFail();
        $this->assertSame('razorpay', $refund->method);
        $this->assertSame('rfnd_TEST1', $refund->gateway_refund_id);
        $this->assertSame('processed', $refund->gateway_status);
    }

    public function test_when_razorpay_refuses_nothing_is_recorded_and_the_reason_is_shown(): void
    {
        Http::fake(['api.razorpay.com/*' => Http::response(['error' => ['description' => 'The payment has been fully refunded already']], 400)]);
        $payment = $this->onlineSale();

        $this->refund($payment, ['cancel_membership' => '1'])
            ->assertSessionHasErrors(['refund' => 'Razorpay did not accept the refund: The payment has been fully refunded already. Nothing was refunded.']);

        $this->assertSame(0, Refund::count());
        $this->assertNull($payment->membership->fresh()->cancelled_at);
    }

    public function test_an_unreachable_razorpay_records_nothing(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->refund($this->onlineSale())->assertSessionHasErrors('refund');
        $this->assertSame(0, Refund::count());
    }

    // ---- who may refund ----------------------------------------------------------------------

    public function test_only_people_with_the_refund_permission_can_refund(): void
    {
        $payment = $this->sale();

        $this->refund($payment, [], $this->userWithRole(RoleName::Trainer))->assertForbidden();
        $this->refund($payment, [], $this->customer())->assertForbidden();

        Role::findByName('admin')->revokePermissionTo('payments.refund');
        $this->refund($payment, [], $this->admin())->assertForbidden();

        $this->assertSame(0, Refund::count());
    }

    public function test_the_refund_form_is_only_offered_to_people_who_may_use_it(): void
    {
        $payment = $this->sale();

        $this->actingAs($this->admin())->get(route('admin.payments.show', $payment))->assertSee('Refund this payment');

        Role::findByName('admin')->revokePermissionTo('payments.refund');
        $this->actingAs($this->admin())->get(route('admin.payments.show', $payment))->assertOk()->assertDontSee('Refund this payment');
    }

    // ---- what people see afterwards ----------------------------------------------------------

    public function test_the_payments_list_marks_refunded_payments_and_shows_what_was_kept(): void
    {
        $this->refund($this->sale(), ['amount' => '500']);

        $this->actingAs($this->admin())->get(route('admin.payments.index'))
            ->assertOk()->assertSee('Part refunded')->assertSee('₹500 refunded')->assertSee('₹1,000 kept');
    }

    public function test_the_customer_sees_the_refund_on_their_receipt(): void
    {
        $customer = $this->customer();
        $payment = $this->sale([], $customer);
        $this->refund($payment, ['amount' => '500', 'reason' => 'Changed plan']);

        $this->actingAs($customer)->get(route('my-payments'))->assertOk()->assertSee('Part refunded');
        $this->actingAs($customer)->get(route('my-payments.show', $payment))
            ->assertOk()->assertSee('Partly refunded')->assertSee('Changed plan')->assertSee('₹1,000');
    }

    public function test_the_report_shows_refunds_on_the_day_they_were_made_without_rewriting_old_income(): void
    {
        $payment = $this->sale(['paid_at' => '2026-10-20 09:00:00']);
        $this->refund($payment, ['amount' => '400']);          // today, 17 Nov

        $october = (new ReportService)->build(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'))['revenue'];
        $this->assertSame(1500.0, $october['total']);
        $this->assertSame(0.0, $october['refunded']);

        $november = (new ReportService)->build(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))['revenue'];
        $this->assertSame(0.0, $november['total']);
        $this->assertSame(400.0, $november['refunded']);
        $this->assertSame(-400.0, $november['net']);
    }

    public function test_the_payments_csv_lists_refunds_as_negative_rows(): void
    {
        $this->refund($this->sale(), ['amount' => '400']);

        $csv = $this->actingAs($this->admin())
            ->get(route('admin.reports.payments-csv', ['from' => '2026-11-01', 'to' => '2026-11-30']))
            ->streamedContent();

        $this->assertStringContainsString('1500.00,Payment', $csv);
        $this->assertStringContainsString('-400.00,Refund', $csv);
    }
}

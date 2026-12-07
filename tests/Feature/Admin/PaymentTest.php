<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Receipts for desk sales, Razorpay checkout, and the Razorpay webhook.
 */
class PaymentTest extends RbacTestCase
{
    private const KEY_SECRET = 'test_key_secret';

    private const WEBHOOK_SECRET = 'test_webhook_secret';

    protected function setUp(): void
    {
        parent::setUp();

        // Wednesday 7 Oct 2026.
        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));

        config([
            'services.razorpay.key_id' => 'rzp_test_abc',
            'services.razorpay.key_secret' => self::KEY_SECRET,
            'services.razorpay.webhook_secret' => self::WEBHOOK_SECRET,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function plan(array $overrides = []): MembershipPlan
    {
        return MembershipPlan::factory()->create($overrides + ['name' => 'Monthly', 'price' => 1500, 'duration_days' => 30]);
    }

    private function membership(User $customer, MembershipPlan $plan, string $start, array $overrides = []): Membership
    {
        $s = Carbon::parse($start);

        return Membership::create($overrides + [
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'starts_on' => $s,
            'ends_on' => $s->copy()->addDays($plan->duration_days - 1),
            'amount_paid' => $plan->price,
            'payment_method' => 'cash',
        ]);
    }

    private function fakeRazorpayOrder(string $orderId = 'order_TEST1'): void
    {
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => $orderId, 'amount' => 150000, 'currency' => 'INR'])]);
    }

    private function checkoutSignature(string $orderId, string $paymentId, string $secret = self::KEY_SECRET): string
    {
        return hash_hmac('sha256', $orderId.'|'.$paymentId, $secret);
    }

    /** Customer picks a plan; returns the pending payment. */
    private function startCheckout(User $customer, MembershipPlan $plan, string $orderId = 'order_TEST1'): Payment
    {
        $this->fakeRazorpayOrder($orderId);

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $plan->id])->assertRedirect();

        return Payment::where('customer_id', $customer->id)->latest('id')->firstOrFail();
    }

    private function webhook(array $payload, ?string $secret = self::WEBHOOK_SECRET)
    {
        $body = json_encode($payload);
        $signature = $secret === null ? 'nope' : hash_hmac('sha256', $body, $secret);

        return $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
        ], $body);
    }

    private function capturedEvent(string $orderId, string $paymentId, int $amountPaise = 150000, string $event = 'payment.captured'): array
    {
        return [
            'event' => $event,
            'payload' => ['payment' => ['entity' => ['id' => $paymentId, 'order_id' => $orderId, 'amount' => $amountPaise, 'currency' => 'INR', 'status' => 'captured']]],
        ];
    }

    // ---- desk sales -------------------------------------------------------

    public function test_a_desk_sale_gets_a_payment_row_and_a_numbered_receipt(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();

        $this->actingAs($this->admin())->post(route('admin.memberships.store'), [
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-07',
            'amount_paid' => 1400, 'payment_method' => 'upi',
        ])->assertRedirect();

        $payment = Payment::firstOrFail();
        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertSame('1400.00', $payment->amount);
        $this->assertSame('upi', $payment->method);
        $this->assertSame($customer->id, $payment->customer_id);
        $this->assertMatchesRegularExpression('/^RCPT-2026-\d{6}$/', $payment->receipt_number);
        $this->assertSame(Membership::firstOrFail()->id, $payment->membership_id);
        $this->assertStringContainsString('Monthly', $payment->description);
    }

    public function test_a_free_sale_creates_no_payment(): void
    {
        $this->actingAs($this->admin())->post(route('admin.memberships.store'), [
            'customer_id' => $this->customer()->id, 'plan_id' => $this->plan()->id, 'starts_on' => '2026-10-07',
            'amount_paid' => 0, 'payment_method' => 'cash',
        ])->assertRedirect();

        $this->assertSame(0, Payment::count());
    }

    public function test_correcting_the_amount_on_a_desk_sale_updates_the_receipt(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.memberships.store'), [
            'customer_id' => $this->customer()->id, 'plan_id' => $this->plan()->id, 'starts_on' => '2026-10-07',
            'amount_paid' => 1500, 'payment_method' => 'cash',
        ]);
        $membership = Membership::firstOrFail();

        $this->put(route('admin.memberships.update', $membership), [
            'starts_on' => '2026-10-07', 'ends_on' => '2026-11-05', 'amount_paid' => 1200, 'payment_method' => 'card',
        ])->assertRedirect();

        $payment = Payment::firstOrFail();
        $this->assertSame('1200.00', $payment->amount);
        $this->assertSame('card', $payment->method);
        $this->assertSame(1, Payment::count());
    }

    public function test_existing_memberships_are_backfilled_with_payments_by_the_migration(): void
    {
        $customer = $this->customer();
        $membership = $this->membership($customer, $this->plan(), '2026-09-01');
        Payment::query()->delete();

        $migration = require database_path('migrations/2026_10_15_100100_backfill_payments_for_existing_memberships.php');
        $migration->up();
        $migration->up(); // running twice must not duplicate

        $payment = Payment::where('membership_id', $membership->id)->firstOrFail();
        $this->assertSame(1, Payment::count());
        $this->assertSame('1500.00', $payment->amount);
        $this->assertNotNull($payment->receipt_number);
    }

    // ---- staff screens ----------------------------------------------------

    public function test_only_staff_with_the_permission_see_payments(): void
    {
        $this->get(route('admin.payments.index'))->assertRedirect(route('login'));

        foreach ([$this->customer(), $this->userWithRole(RoleName::Trainer)] as $user) {
            $this->actingAs($user)->get(route('admin.payments.index'))->assertForbidden();
        }

        $this->actingAs($this->admin())->get(route('admin.payments.index'))->assertOk();
    }

    public function test_the_payments_list_filters_and_totals_and_the_receipt_prints(): void
    {
        $admin = $this->admin();
        $priya = $this->customer(['name' => 'Priya Sharma']);
        $rahul = $this->customer(['name' => 'Rahul Verma']);
        $plan = $this->plan();

        $this->actingAs($admin);
        foreach ([[$priya, 'cash', 1000], [$rahul, 'upi', 2500]] as [$c, $method, $amount]) {
            $this->post(route('admin.memberships.store'), [
                'customer_id' => $c->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-07', 'amount_paid' => $amount, 'payment_method' => $method,
            ]);
        }

        $this->get(route('admin.payments.index'))->assertOk()->assertSee('Priya Sharma')->assertSee('Rahul Verma')->assertSee('₹3,500');

        $this->get(route('admin.payments.index', ['search' => 'Priya']))->assertSee('Priya Sharma')->assertDontSee('Rahul Verma');
        $this->get(route('admin.payments.index', ['method' => 'upi']))->assertSee('Rahul Verma')->assertDontSee('Priya Sharma');

        $payment = Payment::where('customer_id', $priya->id)->firstOrFail();
        $this->get(route('admin.payments.show', $payment))
            ->assertOk()
            ->assertSee($payment->receipt_number)
            ->assertSee('Priya Sharma')
            ->assertSee('₹1,000');
    }

    // ---- online checkout --------------------------------------------------

    public function test_a_customer_can_pay_online_and_gets_a_membership_and_receipt(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();

        $payment = $this->startCheckout($customer, $plan, 'order_ABC');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.razorpay.com/v1/orders'
            && $r['amount'] === 150000 && $r['currency'] === 'INR');

        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame('order_ABC', $payment->gateway_order_id);
        $this->assertSame(0, Membership::count(), 'nothing is activated before the money arrives');

        $this->get(route('my-payments.pay', $payment))->assertOk()->assertSee('order_ABC')->assertSee('rzp_test_abc')->assertDontSee(self::KEY_SECRET);

        $this->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_111',
            'razorpay_order_id' => 'order_ABC',
            'razorpay_signature' => $this->checkoutSignature('order_ABC', 'pay_111'),
        ])->assertRedirect(route('my-payments.show', $payment));

        $payment->refresh();
        $membership = Membership::firstOrFail();
        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertSame('pay_111', $payment->gateway_payment_id);
        $this->assertSame($membership->id, $payment->membership_id);
        $this->assertSame('online', $membership->payment_method);
        $this->assertSame('1500.00', $membership->amount_paid);
        $this->assertSame('2026-10-07', $membership->starts_on->toDateString());
        $this->assertSame('2026-11-05', $membership->ends_on->toDateString());
        $this->assertMatchesRegularExpression('/^RCPT-2026-\d{6}$/', $payment->receipt_number);

        $this->get(route('my-payments.show', $payment))->assertOk()->assertSee($payment->receipt_number)->assertSee('₹1,500');
        $this->get(route('my-payments'))->assertOk()->assertSee($payment->receipt_number);
    }

    public function test_a_forged_or_wrong_signature_activates_nothing(): void
    {
        $customer = $this->customer();
        $payment = $this->startCheckout($customer, $this->plan(), 'order_ABC');

        $bad = [
            ['razorpay_order_id' => 'order_ABC', 'razorpay_signature' => $this->checkoutSignature('order_ABC', 'pay_111', 'someone-elses-secret')],
            ['razorpay_order_id' => 'order_OTHER', 'razorpay_signature' => $this->checkoutSignature('order_OTHER', 'pay_111')],
            ['razorpay_order_id' => 'order_ABC', 'razorpay_signature' => 'garbage'],
        ];

        foreach ($bad as $fields) {
            $this->post(route('my-payments.verify', $payment), $fields + ['razorpay_payment_id' => 'pay_111'])
                ->assertRedirect(route('my-membership'))
                ->assertSessionHasErrors('payment');
        }

        $this->assertSame(0, Membership::count());
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
    }

    public function test_confirming_the_same_payment_twice_creates_one_membership(): void
    {
        $customer = $this->customer();
        $payment = $this->startCheckout($customer, $this->plan(), 'order_ABC');
        $fields = ['razorpay_payment_id' => 'pay_111', 'razorpay_order_id' => 'order_ABC', 'razorpay_signature' => $this->checkoutSignature('order_ABC', 'pay_111')];

        $this->post(route('my-payments.verify', $payment), $fields)->assertRedirect();
        $this->post(route('my-payments.verify', $payment), $fields)->assertRedirect();

        $this->assertSame(1, Membership::count());
        $this->assertSame(1, Payment::paid()->count());
    }

    public function test_pressing_pay_twice_reuses_the_same_order(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();

        $first = $this->startCheckout($customer, $plan, 'order_ONE');
        $second = $this->startCheckout($customer, $plan, 'order_TWO');

        $this->assertSame($first->id, $second->id);
        $this->assertSame('order_ONE', $second->gateway_order_id);
        $this->assertSame(1, Payment::count());
    }

    public function test_the_price_comes_from_the_plan_not_the_browser(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $this->fakeRazorpayOrder();

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $plan->id, 'amount' => 1, 'price' => 1]);

        Http::assertSent(fn (Request $r) => $r['amount'] === 150000);
        $this->assertSame('1500.00', Payment::firstOrFail()->amount);
    }

    public function test_online_payment_is_refused_when_razorpay_is_not_set_up(): void
    {
        config(['services.razorpay.key_id' => null, 'services.razorpay.key_secret' => null]);
        Http::fake();

        $this->actingAs($this->customer())->post(route('my-payments.checkout'), ['plan_id' => $this->plan()->id])
            ->assertRedirect(route('my-membership'))
            ->assertSessionHasErrors('payment');

        Http::assertNothingSent();
        $this->assertSame(0, Payment::count());
    }

    public function test_a_gateway_error_leaves_no_half_finished_payment(): void
    {
        Http::fake(['api.razorpay.com/*' => Http::response(['error' => ['description' => 'Authentication failed']], 401)]);

        $this->actingAs($this->customer())->post(route('my-payments.checkout'), ['plan_id' => $this->plan()->id])
            ->assertRedirect(route('my-membership'))
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Payment::count());
    }

    public function test_a_member_in_the_middle_of_a_long_membership_cannot_buy_another_yet(): void
    {
        $customer = $this->customer();
        $this->membership($customer, $this->plan(), '2026-10-01'); // runs to 30 Oct: 24 days left
        Http::fake();

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $this->plan(['name' => 'Other'])->id])
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Payment::count());
    }

    public function test_renewing_in_the_last_days_starts_the_day_after_the_current_one_ends(): void
    {
        $customer = $this->customer();
        $this->membership($customer, $this->plan(), '2026-09-15'); // ends 14 Oct: 8 days left
        $plan = $this->plan(['name' => 'Quarterly', 'price' => 4000, 'duration_days' => 90]);
        $this->fakeRazorpayOrder('order_RENEW');

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $plan->id]);
        $payment = Payment::latest('id')->firstOrFail();
        $this->assertSame('2026-10-15', $payment->starts_on->toDateString());

        $this->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_9', 'razorpay_order_id' => 'order_RENEW',
            'razorpay_signature' => $this->checkoutSignature('order_RENEW', 'pay_9'),
        ]);

        $renewed = Membership::where('plan_id', $plan->id)->firstOrFail();
        $this->assertSame('2026-10-15', $renewed->starts_on->toDateString());
        $this->assertSame('2027-01-12', $renewed->ends_on->toDateString());
    }

    public function test_if_staff_sold_something_meanwhile_the_paid_membership_moves_after_it(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $payment = $this->startCheckout($customer, $plan, 'order_RACE'); // promised 7 Oct

        // While the customer was in the Razorpay window, the desk sold them a week.
        $this->membership($customer, $this->plan(['name' => 'Week', 'duration_days' => 7]), '2026-10-07');

        $this->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_5', 'razorpay_order_id' => 'order_RACE',
            'razorpay_signature' => $this->checkoutSignature('order_RACE', 'pay_5'),
        ])->assertRedirect(route('my-payments.show', $payment));

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status, 'money was taken, so the payment is recorded');
        $paid = Membership::where('plan_id', $plan->id)->firstOrFail();
        $this->assertSame('2026-10-14', $paid->starts_on->toDateString());
    }

    public function test_customers_cannot_touch_each_others_payments(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $payment = $this->startCheckout($owner, $this->plan(), 'order_ABC');

        $this->actingAs($other);
        $this->get(route('my-payments.pay', $payment))->assertNotFound();
        $this->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_ABC',
            'razorpay_signature' => $this->checkoutSignature('order_ABC', 'pay_1'),
        ])->assertNotFound();

        $paid = $payment->forceFill(['status' => 'paid', 'paid_at' => now(), 'receipt_number' => 'RCPT-2026-000001'])->saveQuietly();
        $this->get(route('my-payments.show', $payment))->assertNotFound();
        $this->assertSame(0, Membership::count());
    }

    public function test_staff_roles_cannot_use_the_customer_checkout(): void
    {
        $this->actingAs($this->userWithRole(RoleName::Trainer))->post(route('my-payments.checkout'), ['plan_id' => 1])->assertForbidden();
    }

    public function test_an_online_membership_amount_cannot_be_edited_by_staff(): void
    {
        $customer = $this->customer();
        $payment = $this->startCheckout($customer, $this->plan(), 'order_ABC');
        $this->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_ABC',
            'razorpay_signature' => $this->checkoutSignature('order_ABC', 'pay_1'),
        ]);
        $membership = Membership::firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.memberships.update', $membership), [
            'starts_on' => '2026-10-07', 'ends_on' => '2026-11-10', 'amount_paid' => 1, 'payment_method' => 'cash', 'notes' => 'extended',
        ])->assertRedirect();

        $membership->refresh();
        $this->assertSame('1500.00', $membership->amount_paid);
        $this->assertSame('online', $membership->payment_method);
        $this->assertSame('2026-11-10', $membership->ends_on->toDateString(), 'dates and notes can still be corrected');
        $this->assertSame('1500.00', $payment->fresh()->amount);
    }

    // ---- webhook ----------------------------------------------------------

    public function test_the_webhook_rejects_a_bad_signature(): void
    {
        $payment = $this->startCheckout($this->customer(), $this->plan(), 'order_ABC');

        $this->webhook($this->capturedEvent('order_ABC', 'pay_1'), 'wrong-secret')->assertStatus(400);
        $this->webhook($this->capturedEvent('order_ABC', 'pay_1'), null)->assertStatus(400);

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(0, Membership::count());
    }

    public function test_the_webhook_activates_a_membership_when_the_browser_never_came_back(): void
    {
        $customer = $this->customer();
        $payment = $this->startCheckout($customer, $this->plan(), 'order_ABC');

        $this->webhook($this->capturedEvent('order_ABC', 'pay_77'))->assertOk();

        $payment->refresh();
        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertSame('pay_77', $payment->gateway_payment_id);
        $this->assertNotNull($payment->receipt_number);
        $this->assertSame(1, Membership::where('customer_id', $customer->id)->count());
    }

    public function test_the_webhook_and_the_browser_together_still_make_one_membership(): void
    {
        $payment = $this->startCheckout($this->customer(), $this->plan(), 'order_ABC');

        $this->webhook($this->capturedEvent('order_ABC', 'pay_1'))->assertOk();
        $this->webhook($this->capturedEvent('order_ABC', 'pay_1', event: 'order.paid'))->assertOk();
        $this->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_ABC',
            'razorpay_signature' => $this->checkoutSignature('order_ABC', 'pay_1'),
        ])->assertRedirect();

        $this->assertSame(1, Membership::count());
        $this->assertSame(1, Payment::paid()->count());
    }

    public function test_the_webhook_ignores_a_payment_of_the_wrong_amount(): void
    {
        $payment = $this->startCheckout($this->customer(), $this->plan(), 'order_ABC');

        $this->webhook($this->capturedEvent('order_ABC', 'pay_1', amountPaise: 100))->assertOk();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(0, Membership::count());
    }

    public function test_the_webhook_records_failures_and_ignores_unknown_orders_and_events(): void
    {
        $payment = $this->startCheckout($this->customer(), $this->plan(), 'order_ABC');

        $this->webhook(['event' => 'payment.failed', 'payload' => ['payment' => ['entity' => [
            'id' => 'pay_9', 'order_id' => 'order_ABC', 'error_description' => 'Insufficient funds',
        ]]]])->assertOk();

        $payment->refresh();
        $this->assertSame(Payment::STATUS_FAILED, $payment->status);
        $this->assertSame('Insufficient funds', $payment->failure_reason);

        $this->webhook($this->capturedEvent('order_NOT_OURS', 'pay_2'))->assertOk();
        $this->webhook(['event' => 'refund.created', 'payload' => []])->assertOk();
        $this->assertSame(0, Membership::count());
    }

    public function test_a_failed_attempt_that_later_succeeds_in_the_same_window_still_activates(): void
    {
        $payment = $this->startCheckout($this->customer(), $this->plan(), 'order_ABC');
        $this->webhook(['event' => 'payment.failed', 'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_ABC']]]]);

        $this->webhook($this->capturedEvent('order_ABC', 'pay_2'))->assertOk();

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->assertSame(1, Membership::count());
    }

    public function test_a_late_failure_message_never_downgrades_a_paid_payment(): void
    {
        $payment = $this->startCheckout($this->customer(), $this->plan(), 'order_ABC');
        $this->webhook($this->capturedEvent('order_ABC', 'pay_2'));

        $this->webhook(['event' => 'payment.failed', 'payload' => ['payment' => ['entity' => ['id' => 'pay_1', 'order_id' => 'order_ABC']]]])->assertOk();

        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
    }
}

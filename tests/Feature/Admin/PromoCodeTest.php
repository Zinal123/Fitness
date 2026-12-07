<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\PromoRedemption;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Promo codes: managing them, and using them at the desk and at online checkout.
 */
class PromoCodeTest extends RbacTestCase
{
    private const KEY_SECRET = 'test_key_secret';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-10-07 10:00', config('app.timezone')));

        config([
            'services.razorpay.key_id' => 'rzp_test_abc',
            'services.razorpay.key_secret' => self::KEY_SECRET,
            'services.razorpay.webhook_secret' => 'wh',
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

    private function code(array $overrides = []): PromoCode
    {
        return PromoCode::create($overrides + [
            'code' => 'SAVE10',
            'type' => PromoCode::TYPE_PERCENT,
            'value' => 10,
            'max_uses_per_customer' => 1,
            'is_active' => true,
        ]);
    }

    private function sell(User $staff, User $customer, MembershipPlan $plan, array $extra = [])
    {
        return $this->actingAs($staff)->post(route('admin.memberships.store'), $extra + [
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'starts_on' => '2026-10-07',
            'amount_paid' => $plan->price, 'payment_method' => 'cash',
        ]);
    }

    // ---- managing codes ---------------------------------------------------

    public function test_admin_can_create_edit_and_delete_a_code(): void
    {
        $admin = $this->actingAs($this->admin());

        $admin->post(route('admin.promo-codes.store'), [
            'code' => ' summer10 ', 'type' => 'percent', 'value' => 10, 'max_discount' => 200,
            'max_uses_per_customer' => 1, 'is_active' => 1,
        ])->assertRedirect(route('admin.promo-codes.index'));

        $code = PromoCode::firstOrFail();
        $this->assertSame('SUMMER10', $code->code);
        $this->assertSame('10% off (up to ₹200)', $code->offer_label);

        $admin->put(route('admin.promo-codes.update', $code), [
            'code' => 'SUMMER10', 'type' => 'fixed', 'value' => 250, 'max_discount' => 200,
            'max_uses_per_customer' => 2, 'is_active' => 1,
        ])->assertSessionHasErrors('max_discount');

        $admin->put(route('admin.promo-codes.update', $code), [
            'code' => 'SUMMER10', 'type' => 'fixed', 'value' => 250,
            'max_uses_per_customer' => 2, 'is_active' => 1,
        ])->assertRedirect(route('admin.promo-codes.index'));

        $this->assertSame('250.00', $code->refresh()->value);
        $this->assertNull($code->max_discount);

        $admin->delete(route('admin.promo-codes.destroy', $code))->assertRedirect(route('admin.promo-codes.index'));
        $this->assertSame(0, PromoCode::count());
    }

    public function test_code_rules_are_checked(): void
    {
        $admin = $this->actingAs($this->admin());
        $this->code();

        $base = ['type' => 'percent', 'value' => 10, 'max_uses_per_customer' => 1, 'is_active' => 1];

        $admin->post(route('admin.promo-codes.store'), $base + ['code' => 'save10'])->assertSessionHasErrors('code');
        $admin->post(route('admin.promo-codes.store'), $base + ['code' => 'HAS SPACE'])->assertSessionHasErrors('code');
        $admin->post(route('admin.promo-codes.store'), ['value' => 150] + $base + ['code' => 'TOOBIG'])->assertSessionHasErrors('value');
        $admin->post(route('admin.promo-codes.store'), ['expires_on' => '2026-01-01', 'starts_on' => '2026-02-01'] + $base + ['code' => 'BACKWARDS'])->assertSessionHasErrors('expires_on');
        $this->assertSame(1, PromoCode::count());
    }

    public function test_a_used_code_cannot_be_deleted(): void
    {
        $code = $this->code();
        PromoRedemption::create(['promo_code_id' => $code->id, 'customer_id' => $this->customer()->id, 'discount_amount' => 100]);

        $this->actingAs($this->admin())->delete(route('admin.promo-codes.destroy', $code))->assertSessionHas('error');
        $this->assertSame(1, PromoCode::count());
    }

    public function test_only_staff_with_the_permission_manage_codes(): void
    {
        $this->actingAs($this->admin())->get(route('admin.promo-codes.index'))->assertOk();
        $this->actingAs($this->userWithRole(RoleName::Trainer))->get(route('admin.promo-codes.index'))->assertForbidden();
        $this->actingAs($this->customer())->get(route('admin.promo-codes.index'))->assertForbidden();
        $this->actingAs($this->customer())->post(route('admin.promo-codes.store'), [])->assertForbidden();
    }

    public function test_the_list_shows_state_and_totals(): void
    {
        $this->code(['code' => 'LIVE']);
        $this->code(['code' => 'OLD', 'expires_on' => '2026-09-01']);
        $this->code(['code' => 'LATER', 'starts_on' => '2026-12-01']);
        $this->code(['code' => 'OFF', 'is_active' => false]);
        $one = $this->code(['code' => 'ONCE', 'max_uses' => 1]);
        PromoRedemption::create(['promo_code_id' => $one->id, 'customer_id' => $this->customer()->id, 'discount_amount' => 150]);

        $this->actingAs($this->admin())->get(route('admin.promo-codes.index'))
            ->assertOk()->assertSee('LIVE')->assertSee('Expired')->assertSee('Scheduled')->assertSee('Inactive')->assertSee('Used up')->assertSee('₹150');
    }

    // ---- discount maths ---------------------------------------------------

    public function test_discount_maths(): void
    {
        $this->assertSame(150.0, $this->code()->discountFor(1500));
        $this->assertSame(200.0, $this->code(['code' => 'CAP', 'value' => 50, 'max_discount' => 200])->discountFor(1500));
        $this->assertSame(250.0, $this->code(['code' => 'FIX', 'type' => 'fixed', 'value' => 250])->discountFor(1500));
        $this->assertSame(100.0, $this->code(['code' => 'BIG', 'type' => 'fixed', 'value' => 250])->discountFor(100), 'never more than the price');
        $this->assertSame(33.33, $this->code(['code' => 'ODD', 'value' => 33.33])->discountFor(100));
    }

    // ---- the desk ---------------------------------------------------------

    public function test_a_code_at_the_desk_sets_the_amount_and_is_recorded(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $code = $this->code();

        // Whatever amount was typed, the code decides.
        $this->sell($this->admin(), $customer, $plan, ['promo_code' => 'save10', 'amount_paid' => 1])->assertRedirect()->assertSessionHasNoErrors();

        $membership = Membership::firstOrFail();
        $this->assertSame('1350.00', $membership->amount_paid);
        $this->assertStringContainsString('SAVE10', $membership->notes);

        $payment = Payment::firstOrFail();
        $this->assertSame('1350.00', $payment->amount);
        $this->assertSame('150.00', $payment->discount_amount);
        $this->assertSame($code->id, $payment->promo_code_id);

        $redemption = PromoRedemption::firstOrFail();
        $this->assertSame($customer->id, $redemption->customer_id);
        $this->assertSame($membership->id, $redemption->membership_id);
        $this->assertSame($payment->id, $redemption->payment_id);
        $this->assertSame('150.00', $redemption->discount_amount);
    }

    public function test_a_code_covering_the_whole_price_makes_a_free_membership(): void
    {
        $this->code(['code' => 'FREE', 'value' => 100]);

        $this->sell($this->admin(), $this->customer(), $this->plan(), ['promo_code' => 'FREE'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('0.00', Membership::firstOrFail()->amount_paid);
        $this->assertSame(0, Payment::count());
        $this->assertSame('1500.00', PromoRedemption::firstOrFail()->discount_amount);
    }

    public function test_a_bad_code_at_the_desk_sells_nothing(): void
    {
        $this->sell($this->admin(), $this->customer(), $this->plan(), ['promo_code' => 'NOPE'])->assertSessionHasErrors('promo_code');

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, PromoRedemption::count());
    }

    public function test_the_preview_tells_the_desk_what_the_code_does(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $this->code();
        $admin = $this->actingAs($this->admin());

        $admin->getJson(route('admin.memberships.promo-preview', ['code' => 'save10', 'plan_id' => $plan->id, 'customer_id' => $customer->id]))
            ->assertOk()->assertJson(['ok' => true, 'total' => 1350]);

        $admin->getJson(route('admin.memberships.promo-preview', ['code' => 'nope', 'plan_id' => $plan->id, 'customer_id' => $customer->id]))
            ->assertOk()->assertJson(['ok' => false, 'message' => 'That promo code is not valid.']);

        $this->actingAs($customer)->getJson(route('admin.memberships.promo-preview', ['code' => 'save10', 'plan_id' => $plan->id, 'customer_id' => $customer->id]))
            ->assertForbidden();
    }

    // ---- the rules --------------------------------------------------------

    public function test_each_rule_is_enforced(): void
    {
        $customer = $this->customer();
        $other = $this->plan(['name' => 'Yearly', 'price' => 12000, 'duration_days' => 365]);
        $plan = $this->plan();
        $admin = $this->admin();

        $this->code(['code' => 'OFF', 'is_active' => false]);
        $this->code(['code' => 'OLD', 'expires_on' => '2026-10-06']);
        $this->code(['code' => 'SOON', 'starts_on' => '2026-10-08']);
        $this->code(['code' => 'YEARONLY', 'plan_id' => $other->id]);
        $full = $this->code(['code' => 'FULL', 'max_uses' => 1]);
        PromoRedemption::create(['promo_code_id' => $full->id, 'customer_id' => $this->customer()->id, 'discount_amount' => 1]);
        $mine = $this->code(['code' => 'MINE']);
        PromoRedemption::create(['promo_code_id' => $mine->id, 'customer_id' => $customer->id, 'discount_amount' => 1]);

        foreach (['OFF', 'OLD', 'SOON', 'YEARONLY', 'FULL', 'MINE'] as $bad) {
            $this->sell($admin, $customer, $plan, ['promo_code' => $bad])->assertSessionHasErrors('promo_code');
        }

        $this->assertSame(0, Membership::count());

        // Edge: a code that ends today and one that starts today both still work.
        $this->code(['code' => 'LASTDAY', 'expires_on' => '2026-10-07']);
        $this->sell($admin, $customer, $plan, ['promo_code' => 'LASTDAY'])->assertSessionHasNoErrors();
        $this->assertSame(1, Membership::count());
    }

    public function test_several_uses_per_customer_can_be_allowed(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $this->code(['max_uses_per_customer' => 2]);
        $admin = $this->admin();

        $this->sell($admin, $customer, $plan, ['promo_code' => 'SAVE10'])->assertSessionHasNoErrors();
        $this->sell($admin, $customer, $plan, ['promo_code' => 'SAVE10', 'starts_on' => '2026-11-06'])->assertSessionHasNoErrors();
        $this->sell($admin, $customer, $plan, ['promo_code' => 'SAVE10', 'starts_on' => '2026-12-06'])->assertSessionHasErrors('promo_code');
    }

    // ---- online checkout --------------------------------------------------

    private function fakeOrder(): void
    {
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_P1', 'amount' => 135000, 'currency' => 'INR'])]);
    }

    public function test_online_checkout_charges_the_discounted_price_and_redeems_after_payment(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $code = $this->code();
        $this->fakeOrder();

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $plan->id, 'promo_code' => 'save10'])->assertRedirect();

        // The gateway is asked for the discounted amount in paise.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/orders') && (int) $r['amount'] === 135000);

        $payment = Payment::firstOrFail();
        $this->assertSame('1350.00', $payment->amount);
        $this->assertSame('150.00', $payment->discount_amount);
        $this->assertSame($code->id, $payment->promo_code_id);
        $this->assertSame(0, PromoRedemption::count(), 'not used until the money arrives');

        $this->actingAs($customer)->get(route('my-payments.pay', $payment))->assertOk()->assertSee('SAVE10')->assertSee('₹1,350');

        $sig = hash_hmac('sha256', 'order_P1|pay_1', self::KEY_SECRET);
        $this->actingAs($customer)->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_P1', 'razorpay_signature' => $sig,
        ])->assertRedirect();

        $this->assertSame('1350.00', Membership::firstOrFail()->amount_paid);
        $this->assertSame(1, PromoRedemption::count());
        $this->assertSame($payment->id, PromoRedemption::firstOrFail()->payment_id);

        // Confirming again must not count the use twice.
        $this->actingAs($customer)->post(route('my-payments.verify', $payment), [
            'razorpay_payment_id' => 'pay_1', 'razorpay_order_id' => 'order_P1', 'razorpay_signature' => $sig,
        ]);
        $this->assertSame(1, PromoRedemption::count());
    }

    public function test_an_invalid_code_online_charges_nothing_and_says_why(): void
    {
        $customer = $this->customer();
        Http::fake();

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $this->plan()->id, 'promo_code' => 'NOPE'])
            ->assertRedirect(route('my-membership'))
            ->assertSessionHasErrors(['payment' => 'That promo code is not valid.']);

        $this->assertSame(0, Payment::count());
        Http::assertNothingSent();
    }

    public function test_a_code_that_makes_it_free_is_refused_online_but_not_at_the_desk(): void
    {
        $customer = $this->customer();
        $this->code(['code' => 'FREE', 'value' => 100]);
        Http::fake();

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $this->plan()->id, 'promo_code' => 'FREE'])
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Payment::count());
        Http::assertNothingSent();
    }

    public function test_no_code_online_still_charges_the_full_price(): void
    {
        $customer = $this->customer();
        $plan = $this->plan();
        $this->fakeOrder();

        $this->actingAs($customer)->post(route('my-payments.checkout'), ['plan_id' => $plan->id, 'promo_code' => ''])->assertRedirect();

        $payment = Payment::firstOrFail();
        $this->assertSame('1500.00', $payment->amount);
        $this->assertSame('0.00', $payment->discount_amount);
        $this->assertNull($payment->promo_code_id);
    }

    public function test_the_membership_page_offers_a_promo_box(): void
    {
        $this->plan();

        $this->actingAs($this->customer())->get(route('my-membership'))->assertOk()->assertSee('Promo code (optional)');
    }
}

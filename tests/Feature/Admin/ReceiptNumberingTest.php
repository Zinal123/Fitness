<?php

namespace Tests\Feature\Admin;

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Services\ReceiptNumbers;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Receipt numbers (A8): consecutive per year, no gaps for abandoned or failed checkouts, never reused. */
class ReceiptNumberingTest extends RbacTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00', config('app.timezone')));

        config(['services.razorpay.key_id' => 'rzp_test_abc', 'services.razorpay.key_secret' => 'test_key_secret']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function sell(string $start = '2026-11-18'): Payment
    {
        $plan = MembershipPlan::where('name', 'Monthly')->first() ?? MembershipPlan::factory()->create(['name' => 'Monthly', 'price' => 1500, 'duration_days' => 30]);

        $this->actingAs($this->admin())->post(route('admin.memberships.store'), [
            'customer_id' => $this->customer()->id, 'plan_id' => $plan->id, 'starts_on' => $start,
            'amount_paid' => 1500, 'payment_method' => 'cash',
        ])->assertRedirect();

        return Payment::latest('id')->firstOrFail();
    }

    public function test_desk_receipts_are_numbered_one_after_another(): void
    {
        $this->assertSame('RCPT-2026-000001', $this->sell()->receipt_number);
        $this->assertSame('RCPT-2026-000002', $this->sell()->receipt_number);
        $this->assertSame('RCPT-2026-000003', $this->sell()->receipt_number);
    }

    public function test_abandoned_and_failed_checkouts_do_not_use_up_a_number(): void
    {
        $plan = MembershipPlan::factory()->create(['name' => 'Monthly', 'price' => 1500, 'duration_days' => 30]);
        $customer = $this->customer();

        // Two online attempts that never get paid: they hold database ids but no receipt number.
        foreach ([Payment::STATUS_PENDING, Payment::STATUS_FAILED] as $status) {
            Payment::create([
                'customer_id' => $customer->id, 'plan_id' => $plan->id, 'amount' => 1500, 'method' => 'online',
                'status' => $status, 'description' => 'Monthly membership', 'gateway' => 'razorpay',
                'gateway_order_id' => 'order_'.$status,
            ]);
        }

        $this->assertSame('RCPT-2026-000001', $this->sell()->receipt_number);
    }

    public function test_an_online_payment_takes_the_next_number_when_it_is_confirmed(): void
    {
        $this->sell();

        $plan = MembershipPlan::where('name', 'Monthly')->firstOrFail();
        $customer = $this->customer();
        $payment = Payment::create([
            'customer_id' => $customer->id, 'plan_id' => $plan->id, 'amount' => 1500, 'method' => 'online',
            'status' => Payment::STATUS_PENDING, 'description' => 'Monthly membership', 'gateway' => 'razorpay',
            'gateway_order_id' => 'order_X1', 'starts_on' => '2026-11-18',
        ]);

        $paid = app(\App\Services\PaymentService::class)->markPaid($payment, 'pay_X1');

        $this->assertSame('RCPT-2026-000002', $paid->receipt_number);
    }

    public function test_a_number_is_given_back_when_the_sale_is_rolled_back(): void
    {
        $numbers = app(ReceiptNumbers::class);

        try {
            DB::transaction(function () use ($numbers) {
                $this->assertSame('RCPT-2026-000001', $numbers->next());

                throw new \RuntimeException('the sale failed after the number was taken');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame('RCPT-2026-000001', $numbers->next());
    }

    public function test_numbering_restarts_each_year(): void
    {
        $numbers = app(ReceiptNumbers::class);

        $this->assertSame('RCPT-2026-000001', $numbers->next(Carbon::parse('2026-12-31 23:00')));
        $this->assertSame('RCPT-2027-000001', $numbers->next(Carbon::parse('2027-01-01 00:30')));
        $this->assertSame('RCPT-2026-000002', $numbers->next(Carbon::parse('2026-12-31 23:30')));
    }

    public function test_numbers_continue_after_receipts_issued_before_the_counter_existed(): void
    {
        // Old numbers embedded the row id and may have gaps: the counter carries on after the highest, never reusing one.
        $customer = $this->customer();
        Payment::create([
            'customer_id' => $customer->id, 'amount' => 1500, 'method' => 'cash', 'status' => Payment::STATUS_PAID,
            'description' => 'Old sale', 'receipt_number' => 'RCPT-2026-000041', 'paid_at' => '2026-03-01 09:00:00',
        ]);
        $this->assertSame(0, DB::table('receipt_sequences')->count());

        $this->assertSame('RCPT-2026-000042', app(ReceiptNumbers::class)->next());
        $this->assertSame('RCPT-2026-000043', app(ReceiptNumbers::class)->next());
    }

    public function test_the_migration_seeds_the_counter_from_existing_receipts(): void
    {
        $customer = $this->customer();

        foreach (['RCPT-2025-000007', 'RCPT-2026-000003', 'RCPT-2026-000010'] as $number) {
            Payment::create([
                'customer_id' => $customer->id, 'amount' => 100, 'method' => 'cash', 'status' => Payment::STATUS_PAID,
                'description' => 'Old sale', 'receipt_number' => $number, 'paid_at' => '2026-03-01 09:00:00',
            ]);
        }

        DB::table('receipt_sequences')->delete();
        (include database_path('migrations/2026_11_18_100000_create_receipt_sequences_table.php'))->down();
        (include database_path('migrations/2026_11_18_100000_create_receipt_sequences_table.php'))->up();

        $this->assertSame(7, (int) DB::table('receipt_sequences')->where('year', 2025)->value('last_number'));
        $this->assertSame(10, (int) DB::table('receipt_sequences')->where('year', 2026)->value('last_number'));
    }
}

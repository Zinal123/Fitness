<?php

namespace App\Services;

use App\Exceptions\PaymentException;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Everything that turns money into memberships and receipts.
 *
 *  - Desk sales: staff sell a plan and take cash/UPI/card; the sale gets a payment row and a receipt.
 *  - Online: the customer pays through Razorpay. The membership is created only once the payment is confirmed,
 *    either by the customer's browser coming back or by Razorpay's webhook (whichever arrives first; the
 *    second is a harmless no-op).
 */
class PaymentService
{
    /** A customer may pay for the next plan once their current one has this few days left (or has ended). */
    public const RENEW_WITHIN_DAYS = 14;

    public function __construct(private RazorpayClient $razorpay, private PromoCodeService $promos, private ReceiptNumbers $receipts)
    {
    }

    // ---- desk sales -----------------------------------------------------------------------------

    /** Gives a membership sold at the desk its payment row and receipt number. Nothing is recorded for a free sale. */
    public function recordDeskSale(Membership $membership, ?User $staff): ?Payment
    {
        if ((float) $membership->amount_paid <= 0) {
            return null;
        }

        $membership->loadMissing('plan');

        return $this->createPaid([
            'customer_id' => $membership->customer_id,
            'membership_id' => $membership->id,
            'plan_id' => $membership->plan_id,
            'created_by' => $staff?->id ?? $membership->created_by,
            'amount' => $membership->amount_paid,
            'method' => $membership->payment_method,
            'description' => $this->describe($membership),
        ]);
    }

    /** Staff corrected the amount or method on a desk sale: keep the receipt in step. Online payments are never edited. */
    public function syncDeskSale(Membership $membership): void
    {
        $payment = $membership->payments()->where('method', '!=', Payment::METHOD_ONLINE)->oldest('id')->first();

        if (! $payment) {
            $this->recordDeskSale($membership, null);

            return;
        }

        $payment->update([
            'amount' => $membership->amount_paid,
            'method' => $membership->payment_method,
            'description' => $this->describe($membership->loadMissing('plan')),
        ]);
    }

    // ---- online ---------------------------------------------------------------------------------

    /** The gym has set up Razorpay, so members can pay (and be sent payment links) online. */
    public function onlinePaymentsEnabled(): bool
    {
        return $this->razorpay->enabled();
    }

    /** Why this customer cannot buy a plan online right now, or null if they can. */
    public function purchaseBlocker(User $customer): ?string
    {
        if (! $this->razorpay->enabled()) {
            return 'Online payment is not available. Please pay at the front desk.';
        }

        if ($customer->memberships()->upcoming()->exists()) {
            return 'You already have a membership that starts soon.';
        }

        $running = $customer->memberships()->runningByDates()->latest('ends_on')->first();

        if ($running && Membership::today()->diffInDays($running->ends_on) + 1 > self::RENEW_WITHIN_DAYS) {
            return 'Your current membership runs until '.$running->ends_on->format('d M Y').'. You can renew in the last '.self::RENEW_WITHIN_DAYS.' days.';
        }

        return null;
    }

    /** The day a new membership for this customer should begin: right after their latest running or upcoming one, else today. */
    public function nextStartFor(User $customer): Carbon
    {
        $latestEnd = $customer->memberships()->notCancelled()->where('ends_on', '>=', now()->toDateString())->max('ends_on');

        return $latestEnd ? Carbon::parse($latestEnd)->addDay() : Membership::today();
    }

    /**
     * Creates the pending payment and its Razorpay order, ready for the checkout page.
     *
     * @throws PaymentException
     */
    public function startOnline(User $customer, MembershipPlan $plan, ?string $promoCode = null): Payment
    {
        if ($blocker = $this->purchaseBlocker($customer)) {
            throw new PaymentException($blocker);
        }

        if (! $plan->is_active) {
            throw new PaymentException('That plan is no longer available.');
        }

        $promo = null;
        $discount = 0.0;
        $total = (float) $plan->price;

        if (filled($promoCode)) {
            $quote = $this->promos->quote($promoCode, $customer, $plan);
            ['promo' => $promo, 'discount' => $discount, 'total' => $total] = $quote;

            // The gateway cannot charge nothing. A code that covers the whole price is redeemed at the desk.
            if ($total < 1) {
                throw new PaymentException('That promo code covers the whole price, so it cannot be used online. Please ask at the front desk.');
            }
        }

        $start = $this->nextStartFor($customer);

        // Clicking "Pay" twice (or going back and forth) must not leave a pile of orders: reuse a fresh one for the same plan.
        $payment = Payment::query()
            ->where('customer_id', $customer->id)->where('plan_id', $plan->id)
            ->where('status', Payment::STATUS_PENDING)->whereNotNull('gateway_order_id')
            ->where('created_at', '>=', now()->subMinutes(30))
            ->where('starts_on', $start->toDateString())
            ->where('amount', $total)
            ->where('promo_code_id', $promo?->id)
            ->latest('id')->first();

        if ($payment) {
            return $payment;
        }

        $payment = Payment::create([
            'customer_id' => $customer->id,
            'plan_id' => $plan->id,
            'promo_code_id' => $promo?->id,
            'amount' => $total,
            'discount_amount' => $discount,
            'currency' => 'INR',
            'method' => Payment::METHOD_ONLINE,
            'status' => Payment::STATUS_PENDING,
            'description' => "{$plan->name} membership ({$plan->duration_label})",
            'starts_on' => $start,
            'gateway' => 'razorpay',
        ]);

        try {
            $orderId = $this->razorpay->createOrder(
                (int) round($total * 100),
                "gym-{$payment->id}",
                ['payment_id' => (string) $payment->id, 'customer' => $customer->email, 'plan' => $plan->name],
            );
        } catch (PaymentException $e) {
            // Nothing was charged and the customer never saw a checkout: drop the attempt.
            $payment->delete();

            throw $e;
        }

        $payment->update(['gateway_order_id' => $orderId]);

        return $payment;
    }

    /**
     * Money has arrived: mark the payment paid, create the membership, issue the receipt.
     * Safe to call any number of times for the same payment (browser return and webhook).
     *
     * @throws PaymentException when the money arrived but there is nothing to give for it (needs a human)
     */
    public function markPaid(Payment $payment, string $gatewayPaymentId): Payment
    {
        return DB::transaction(function () use ($payment, $gatewayPaymentId) {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->isPaid()) {
                return $payment;
            }

            $plan = $payment->plan;

            if (! $plan) {
                Log::critical("Payment #{$payment->id} was paid ({$gatewayPaymentId}) but its plan no longer exists: needs manual follow-up.");

                throw new PaymentException('This payment cannot be matched to a plan. Please contact the gym with your payment id.');
            }

            // The promised start may be stale (paid days later) or taken (staff sold something meanwhile).
            // Never fail after taking money: move the dates instead.
            $start = Carbon::parse($payment->starts_on ?? Membership::today());

            if ($start->lt(Membership::today())) {
                $start = Membership::today();
            }

            $clashEnd = Membership::overlapping($payment->customer_id, $start, $start->copy()->addDays($plan->duration_days - 1))->max('ends_on');

            if ($clashEnd) {
                $start = Carbon::parse($clashEnd)->addDay();
            }

            $membership = Membership::create([
                'customer_id' => $payment->customer_id,
                'plan_id' => $plan->id,
                'created_by' => null,
                'starts_on' => $start,
                'ends_on' => $start->copy()->addDays($plan->duration_days - 1),
                'amount_paid' => $payment->amount,
                'payment_method' => Payment::METHOD_ONLINE,
                'notes' => 'Paid online',
            ]);

            $payment->forceFill([
                'status' => Payment::STATUS_PAID,
                'gateway_payment_id' => $gatewayPaymentId,
                'membership_id' => $membership->id,
                'starts_on' => $start,
                'failure_reason' => null,
                'paid_at' => now(),
            ])->save();

            $payment->forceFill(['receipt_number' => $this->receipts->next($payment->paid_at)])->saveQuietly();

            // The customer paid the discounted price, so the code is used up now even if its limit was reached meanwhile.
            if ($payment->promo_code_id && ($promo = $payment->promoCode)) {
                $this->promos->redeem($promo, $payment->customer, (float) $payment->discount_amount, $membership, $payment);
            }

            Audit::record('payment.received_online', $payment, "{$payment->customer->name} paid ".Money::format($payment->amount)." online for {$plan->name} (receipt {$payment->receipt_number})", [], $payment->customer_id);

            return $payment;
        });
    }

    /** The gateway reported a failed attempt. A payment that already succeeded is never downgraded. */
    public function markFailed(Payment $payment, ?string $reason = null): void
    {
        if ($payment->status === Payment::STATUS_PENDING) {
            $payment->update(['status' => Payment::STATUS_FAILED, 'failure_reason' => mb_substr((string) $reason, 0, 255) ?: null]);
        }
    }

    // ---- helpers --------------------------------------------------------------------------------

    private function describe(Membership $membership): string
    {
        return mb_substr("{$membership->plan->name} membership, {$membership->starts_on->format('d M Y')} to {$membership->ends_on->format('d M Y')}", 0, 255);
    }

    /** @param  array<string, mixed>  $attributes */
    private function createPaid(array $attributes): Payment
    {
        return DB::transaction(function () use ($attributes) {
            // The number comes from the locked yearly counter, inside this transaction: a rollback gives it back, so there are no gaps.
            return Payment::create($attributes + [
                'currency' => 'INR',
                'status' => Payment::STATUS_PAID,
                'paid_at' => now(),
                'receipt_number' => $this->receipts->next(now()),
            ]);
        });
    }
}

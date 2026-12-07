<?php

namespace App\Services;

use App\Exceptions\PaymentException;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Paying money back. An online payment is returned through Razorpay (to the customer's own card, UPI or bank);
 * a desk payment is handed back by staff and recorded here. Either way a refund row is written, the receipt shows it,
 * and the membership can be cancelled in the same step.
 */
class RefundService
{
    public function __construct(private RazorpayClient $razorpay)
    {
    }

    /**
     * @param  string|null  $method  how staff paid it back (cash, upi, ...); ignored for online payments, which always go through Razorpay
     *
     * @throws PaymentException
     */
    public function refund(Payment $payment, float $amount, ?string $method, string $reason, bool $cancelMembership, ?User $staff): Refund
    {
        return DB::transaction(function () use ($payment, $amount, $method, $reason, $cancelMembership, $staff) {
            // Lock the row so two people (or a double click) cannot refund the same money twice.
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! $payment->isPaid()) {
                throw new PaymentException('Only a payment that was received can be refunded.');
            }

            $amount = round($amount, 2);
            $left = $payment->refundable_amount;

            if ($amount <= 0) {
                throw new PaymentException('Enter an amount to refund.');
            }

            if ($amount > $left) {
                throw new PaymentException($left <= 0
                    ? 'This payment has already been refunded in full.'
                    : 'You can refund at most '.Money::format($left).' of this payment.');
            }

            $gatewayId = null;
            $gatewayStatus = null;

            if ($payment->isOnline()) {
                if (blank($payment->gateway_payment_id)) {
                    throw new PaymentException('This online payment has no Razorpay reference, so it cannot be refunded here.');
                }

                $method = Refund::METHOD_GATEWAY;
                $result = $this->razorpay->refund($payment->gateway_payment_id, (int) round($amount * 100), $reason, ['payment_id' => (string) $payment->id]);
                $gatewayId = $result['id'];
                $gatewayStatus = $result['status'];
            } elseif (! array_key_exists((string) $method, Membership::PAYMENT_METHODS)) {
                throw new PaymentException('Choose how the money was paid back.');
            }

            try {
                $refund = Refund::create([
                    'payment_id' => $payment->id,
                    'customer_id' => $payment->customer_id,
                    'amount' => $amount,
                    'method' => $method,
                    'reason' => mb_substr($reason, 0, 255),
                    'gateway_refund_id' => $gatewayId,
                    'gateway_status' => $gatewayStatus,
                    'membership_cancelled' => false,
                    'refunded_by' => $staff?->id,
                    'refunded_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // The gateway already paid the customer back but we could not write it down: someone must record it by hand.
                if ($gatewayId) {
                    Log::critical("Razorpay refund {$gatewayId} of {$amount} for payment #{$payment->id} succeeded but was not saved: ".$e->getMessage());
                }

                throw $e;
            }

            if ($cancelMembership && ($membership = $payment->membership) && $membership->cancelled_at === null) {
                $membership->update(['cancelled_at' => now()]);
                $refund->forceFill(['membership_cancelled' => true])->saveQuietly();

                Audit::record('membership.cancelled', $membership, "Membership #{$membership->id} of {$payment->customer->name} cancelled with a refund of ".Money::format($amount));
            }

            return $refund;
        });
    }
}

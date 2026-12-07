<?php

namespace App\Services;

use App\Exceptions\PaymentException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The little part of Razorpay we need: create an order, and check that a payment or webhook really came from them.
 * https://razorpay.com/docs/payments/server-integration/php/
 */
class RazorpayClient
{
    /** Online payment is on only when both keys are set. */
    public function enabled(): bool
    {
        return filled(config('services.razorpay.key_id')) && filled(config('services.razorpay.key_secret'));
    }

    public function keyId(): string
    {
        return (string) config('services.razorpay.key_id');
    }

    /**
     * @param  int  $amountPaise  1 rupee = 100 paise
     * @param  array<string, string>  $notes  free-form labels that show up in the Razorpay dashboard
     * @return string the Razorpay order id (order_...)
     *
     * @throws PaymentException
     */
    public function createOrder(int $amountPaise, string $receipt, array $notes = []): string
    {
        if (! $this->enabled()) {
            throw new PaymentException('Online payment is not set up yet. Please pay at the front desk.');
        }

        try {
            $response = Http::withBasicAuth($this->keyId(), (string) config('services.razorpay.key_secret'))
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post(rtrim((string) config('services.razorpay.api_base'), '/').'/orders', [
                    'amount' => $amountPaise,
                    'currency' => 'INR',
                    'receipt' => mb_substr($receipt, 0, 40),
                    'notes' => $notes,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Razorpay unreachable: '.$e->getMessage());

            throw new PaymentException('The payment service could not be reached. Please try again in a minute.');
        }

        $orderId = $response->json('id');

        if ($response->failed() || ! is_string($orderId) || $orderId === '') {
            // The body can say why (wrong keys, amount too small...). It is for us, not for the customer.
            Log::error('Razorpay order creation failed', ['status' => $response->status(), 'body' => $response->json()]);

            throw new PaymentException('We could not start the payment. Please try again, or pay at the front desk.');
        }

        return $orderId;
    }

    /**
     * Pays money back to the customer's own card, UPI or bank account.
     * https://razorpay.com/docs/api/refunds/
     *
     * @param  string  $gatewayPaymentId  the pay_... id Razorpay gave when the customer paid
     * @param  int  $amountPaise  1 rupee = 100 paise
     * @return array{id: string, status: string} the refund id (rfnd_...) and its status ("processed" or "pending")
     *
     * @throws PaymentException
     */
    public function refund(string $gatewayPaymentId, int $amountPaise, string $reason, array $notes = []): array
    {
        if (! $this->enabled()) {
            throw new PaymentException('Online payment is not set up, so this refund cannot be sent through Razorpay.');
        }

        try {
            $response = Http::withBasicAuth($this->keyId(), (string) config('services.razorpay.key_secret'))
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->post(rtrim((string) config('services.razorpay.api_base'), '/').'/payments/'.rawurlencode($gatewayPaymentId).'/refund', [
                    'amount' => $amountPaise,
                    'notes' => $notes + ['reason' => mb_substr($reason, 0, 200)],
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Razorpay unreachable while refunding: '.$e->getMessage());

            throw new PaymentException('The payment service could not be reached. Nothing was refunded; please try again in a minute.');
        }

        $id = $response->json('id');

        if ($response->failed() || ! is_string($id) || $id === '') {
            // Razorpay says why (already refunded, balance too low...). Staff may read it; customers never see this screen.
            Log::error('Razorpay refund failed', ['status' => $response->status(), 'body' => $response->json()]);

            $why = $response->json('error.description');

            throw new PaymentException('Razorpay did not accept the refund'.(is_string($why) && $why !== '' ? ': '.rtrim($why, '.') : '').'. Nothing was refunded.');
        }

        return ['id' => $id, 'status' => (string) ($response->json('status') ?: 'pending')];
    }

    /** Razorpay signs "order_id|payment_id" with our secret after a successful checkout. */
    public function verifyCheckoutSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = (string) config('services.razorpay.key_secret');

        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $secret), $signature);
    }

    /** Webhooks are signed over the raw request body with the webhook secret. */
    public function verifyWebhookSignature(string $body, ?string $signature): bool
    {
        $secret = (string) config('services.razorpay.webhook_secret');

        if ($secret === '' || blank($signature)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }
}

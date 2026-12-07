<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentException;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\RazorpayClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Razorpay tells us about payments directly, so a member who paid and then closed the browser still gets their membership.
 *
 * Set up in the Razorpay dashboard (Settings, Webhooks): URL https://<your site>/webhooks/razorpay, the same secret as
 * RAZORPAY_WEBHOOK_SECRET, events payment.captured, order.paid and payment.failed.
 *
 * Anything we cannot or should not act on is answered with 200 so Razorpay does not retry it for a day;
 * only a bad signature is refused.
 */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, RazorpayClient $razorpay, PaymentService $payments): JsonResponse
    {
        if (! $razorpay->verifyWebhookSignature($request->getContent(), $request->header('X-Razorpay-Signature'))) {
            Log::warning('Razorpay webhook with a bad signature from '.$request->ip());

            return response()->json(['status' => 'bad signature'], 400);
        }

        $event = (string) $request->input('event');
        $entity = (array) $request->input('payload.payment.entity', []);
        $orderId = $entity['order_id'] ?? null;
        $gatewayPaymentId = $entity['id'] ?? null;

        if (! in_array($event, ['payment.captured', 'order.paid', 'payment.failed'], true) || ! is_string($orderId) || ! is_string($gatewayPaymentId)) {
            return response()->json(['status' => 'ignored']);
        }

        $payment = Payment::query()->where('gateway_order_id', $orderId)->first();

        if (! $payment) {
            // Not one of ours (another product on the same Razorpay account).
            return response()->json(['status' => 'unknown order']);
        }

        if ($event === 'payment.failed') {
            $payments->markFailed($payment, $entity['error_description'] ?? null);

            return response()->json(['status' => 'noted']);
        }

        // Trust the amount we asked for, not the one in the message: pay-less-than-asked must never buy a membership.
        $expectedPaise = (int) round(((float) $payment->amount) * 100);

        if ((int) ($entity['amount'] ?? 0) !== $expectedPaise || strtoupper((string) ($entity['currency'] ?? 'INR')) !== 'INR') {
            Log::critical("Razorpay payment {$gatewayPaymentId} for payment #{$payment->id} has the wrong amount or currency: not activating.", ['entity' => $entity]);

            return response()->json(['status' => 'amount mismatch']);
        }

        try {
            $payments->markPaid($payment, $gatewayPaymentId);
        } catch (PaymentException $e) {
            // Already logged as critical by the service: a person has to look at it.
            return response()->json(['status' => 'needs attention']);
        }

        return response()->json(['status' => 'ok']);
    }
}

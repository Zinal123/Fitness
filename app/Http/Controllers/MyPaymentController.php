<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentException;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\RazorpayClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Customer portal: my receipts, and paying for a plan online.
 *
 * Flow: checkout (create the order) -> pay (Razorpay window) -> verify (signature check, membership created).
 */
class MyPaymentController extends Controller
{
    public function __construct(private PaymentService $payments, private RazorpayClient $razorpay)
    {
    }

    public function index(Request $request): View
    {
        return view('my-payments', [
            'payments' => $request->user()->payments()->paid()->with(['plan', 'refunds'])->latest('paid_at')->latest('id')->get(),
        ]);
    }

    public function show(Request $request, Payment $payment): View
    {
        $this->authorizeFor('viewOwn', $payment);

        abort_unless($payment->isPaid(), 404);

        return view('my-receipt', ['payment' => $payment->load(['customer', 'plan', 'membership'])]);
    }

    /** Step 1: the customer chose a plan. */
    public function checkout(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'promo_code' => ['nullable', 'string', 'max:32'],
        ]);

        $plan = MembershipPlan::active()->find($data['plan_id']);

        if (! $plan) {
            return redirect()->route('my-membership')->withErrors(['payment' => 'That plan is no longer available.']);
        }

        try {
            $payment = $this->payments->startOnline($request->user(), $plan, $data['promo_code'] ?? null);
        } catch (PaymentException $e) {
            return redirect()->route('my-membership')->withErrors(['payment' => $e->getMessage()])->withInput($request->only('promo_code', 'plan_id'));
        }

        return redirect()->route('my-payments.pay', $payment);
    }

    /** Step 2: the page that opens Razorpay's payment window. */
    public function pay(Request $request, Payment $payment): View|RedirectResponse
    {
        $this->authorizeFor('payOwn', $payment);

        if ($payment->isPaid()) {
            return redirect()->route('my-payments.show', $payment);
        }

        abort_unless($payment->status === Payment::STATUS_PENDING && filled($payment->gateway_order_id) && $this->razorpay->enabled(), 404);

        return view('my-payment-checkout', [
            'payment' => $payment->load('plan'),
            'keyId' => $this->razorpay->keyId(),
            'user' => $request->user(),
        ]);
    }

    /** Step 3: the customer's browser comes back from Razorpay with proof of payment. */
    public function verify(Request $request, Payment $payment): RedirectResponse
    {
        $this->authorizeFor('payOwn', $payment);

        $data = $request->validate([
            'razorpay_payment_id' => ['required', 'string', 'max:64'],
            'razorpay_order_id' => ['required', 'string', 'max:64'],
            'razorpay_signature' => ['required', 'string', 'max:128'],
        ]);

        $genuine = filled($payment->gateway_order_id)
            && hash_equals($payment->gateway_order_id, $data['razorpay_order_id'])
            && $this->razorpay->verifyCheckoutSignature($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature']);

        if (! $genuine) {
            Log::warning("Payment #{$payment->id}: checkout signature did not match.");

            return redirect()->route('my-membership')->withErrors(['payment' => 'We could not confirm that payment. If money left your account it will be refunded automatically, or contact the gym.']);
        }

        try {
            $payment = $this->payments->markPaid($payment, $data['razorpay_payment_id']);
        } catch (PaymentException $e) {
            return redirect()->route('my-membership')->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()->route('my-payments.show', $payment)->with('success', 'Payment received. Your membership is active, and this is your receipt.');
    }

    private function authorizeFor(string $ability, Payment $payment): void
    {
        // A customer asking for someone else's payment learns nothing: it simply does not exist for them.
        abort_unless(request()->user()->can($ability, $payment), 404);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\PaymentException;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Payment;
use App\Services\RefundService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pays money back against a payment. The route is guarded by "can:refund,payment" (permission payments.refund).
 */
class RefundController extends Controller
{
    public function store(Request $request, Payment $payment, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            // Only needed for payments taken at the desk; online payments always go back through Razorpay.
            'method' => [Rule::requiredIf(! $payment->isOnline()), 'nullable', Rule::in(array_keys(Membership::PAYMENT_METHODS))],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'cancel_membership' => ['sometimes', 'boolean'],
        ], [
            'method.required' => 'Choose how the money was paid back.',
            'reason.required' => 'Say why the money is being refunded.',
        ]);

        try {
            $refund = $refunds->refund(
                $payment,
                (float) $data['amount'],
                $data['method'] ?? null,
                $data['reason'],
                $request->boolean('cancel_membership'),
                $request->user(),
            );
        } catch (PaymentException $e) {
            return back()->withInput()->withErrors(['refund' => $e->getMessage()]);
        }

        $note = $refund->isGateway()
            ? ($refund->gateway_status === 'processed' ? 'Razorpay has sent it back to the customer.' : 'Razorpay is sending it back to the customer (usually 5 to 7 working days).')
            : '';

        return redirect()->route('admin.payments.show', $payment)
            ->with('success', trim('Refund of '.Money::format($refund->amount).' recorded. '.$note));
    }
}

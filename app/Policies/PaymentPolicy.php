<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/**
 * Staff with "payments.view" see every payment. Customers see only their own, through the portal.
 */
class PaymentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('payments.view');
    }

    public function view(User $actor, Payment $payment): bool
    {
        return $actor->can('payments.view');
    }

    /** Paying money back. Whether anything is left to refund is checked when it is done. */
    public function refund(User $actor, Payment $payment): bool
    {
        return $actor->can('payments.refund');
    }

    /** Portal: a customer may open their own receipts and nobody else's. */
    public function viewOwn(User $actor, Payment $payment): bool
    {
        return $actor->can('my_payments.view') && $payment->customer_id === $actor->id;
    }

    /** Portal: a customer may pay only for their own pending checkout. */
    public function payOwn(User $actor, Payment $payment): bool
    {
        return $actor->can('my_payments.pay') && $payment->customer_id === $actor->id;
    }
}

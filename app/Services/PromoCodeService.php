<?php

namespace App\Services;

use App\Exceptions\PaymentException;
use App\Models\MembershipPlan;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\PromoRedemption;
use App\Models\User;
use App\Support\Audit;
use App\Support\Money;

/**
 * Checks that a code may be used and records each use, which is how the limits are counted.
 */
class PromoCodeService
{
    /**
     * The code if the customer may use it on this plan today.
     *
     * @throws PaymentException with a message that is safe to show to the person typing the code
     */
    public function validate(?string $code, User $customer, MembershipPlan $plan): PromoCode
    {
        $promo = PromoCode::forCode($code)->first();

        // Wrong, expired and used-up codes get distinct answers where that helps the customer, but never reveal other plans' codes.
        if (! $promo || ! $promo->is_active) {
            throw new PaymentException('That promo code is not valid.');
        }

        $today = Membership::today();

        if ($promo->starts_on && $promo->starts_on->gt($today)) {
            throw new PaymentException('That promo code is not valid yet. It starts on '.$promo->starts_on->format('d M Y').'.');
        }

        if ($promo->expires_on && $promo->expires_on->lt($today)) {
            throw new PaymentException('That promo code has expired.');
        }

        if ($promo->plan_id !== null && $promo->plan_id !== $plan->id) {
            throw new PaymentException('That promo code does not apply to the '.$plan->name.' plan.');
        }

        if ($promo->max_uses !== null && $promo->redemptions()->count() >= $promo->max_uses) {
            throw new PaymentException('That promo code has been fully used.');
        }

        $mine = $promo->redemptions()->where('customer_id', $customer->id)->count();

        if ($mine >= $promo->max_uses_per_customer) {
            throw new PaymentException($promo->max_uses_per_customer === 1 ? 'You have already used that promo code.' : 'You have used that promo code the most times allowed.');
        }

        return $promo;
    }

    /**
     * What the customer pays with the code, for showing before they commit.
     *
     * @return array{promo: PromoCode, price: float, discount: float, total: float}
     */
    public function quote(?string $code, User $customer, MembershipPlan $plan): array
    {
        $promo = $this->validate($code, $customer, $plan);
        $price = (float) $plan->price;
        $discount = $promo->discountFor($price);

        return ['promo' => $promo, 'price' => $price, 'discount' => $discount, 'total' => round($price - $discount, 2)];
    }

    /** Notes that a membership was bought with the code. Called in the same transaction that creates the membership. */
    public function redeem(PromoCode $promo, User $customer, float $discount, ?Membership $membership = null, ?Payment $payment = null): PromoRedemption
    {
        $redemption = PromoRedemption::create([
            'promo_code_id' => $promo->id,
            'customer_id' => $customer->id,
            'membership_id' => $membership?->id,
            'payment_id' => $payment?->id,
            'discount_amount' => $discount,
        ]);

        Audit::record('promo.redeemed', $promo, "{$customer->name} used {$promo->code} and saved ".Money::format($discount), [], $customer->id);

        return $redemption;
    }
}

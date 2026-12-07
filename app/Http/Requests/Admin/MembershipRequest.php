<?php

namespace App\Http\Requests\Admin;

use App\Enums\RoleName;
use App\Exceptions\PaymentException;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Services\PromoCodeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Store: sell a plan to a customer (end date is computed from the plan).
 * Update: adjust dates, payment details and notes of an existing membership.
 */
class MembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function membership(): ?Membership
    {
        $membership = $this->route('membership');

        return $membership instanceof Membership ? $membership : null;
    }

    public function rules(): array
    {
        $rules = [
            'starts_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        // What a customer paid through the gateway is a fact, not something to type over.
        if (! $this->membership()?->isPaidOnline()) {
            $rules['amount_paid'] = ['required', 'numeric', 'min:0', 'max:9999999'];
            $rules['payment_method'] = ['required', Rule::in(array_keys(Membership::PAYMENT_METHODS))];
        }

        if ($this->membership()) {
            $rules['ends_on'] = ['required', 'date', 'after_or_equal:starts_on'];
            $rules['auto_renew'] = ['sometimes', 'boolean'];
        } else {
            $rules['customer_id'] = ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail) {
                $isCustomer = User::query()->role(RoleName::Customer->value)->whereKey($value)->exists();

                if (! $isCustomer) {
                    $fail('Please choose a customer.');
                }
            }];
            $rules['plan_id'] = ['required', 'integer', Rule::exists('membership_plans', 'id')->where('is_active', true)];
            // When given, the code decides the amount: staff cannot type a different one.
            $rules['promo_code'] = ['nullable', 'string', 'max:32'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'plan_id.exists' => 'Please choose an active plan.',
            'ends_on.after_or_equal' => 'The end date cannot be before the start date.',
        ];
    }

    /** The memberships of one customer must not overlap in time. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (! $this->membership() && $this->filled('promo_code')) {
                try {
                    $this->promoQuote();
                } catch (PaymentException $e) {
                    $validator->errors()->add('promo_code', $e->getMessage());

                    return;
                }
            }

            $start = Carbon::parse($this->input('starts_on'));
            $existing = $this->membership();

            if ($existing) {
                $customerId = $existing->customer_id;
                $end = Carbon::parse($this->input('ends_on'));
            } else {
                $customerId = (int) $this->input('customer_id');
                $end = $this->endsOnForNewMembership($start);
            }

            $clash = Membership::overlapping($customerId, $start, $end, $existing?->id)->with('plan')->first();

            if ($clash) {
                $validator->errors()->add(
                    'starts_on',
                    "Overlaps the {$clash->plan->name} membership ({$clash->starts_on->format('d M Y')} – {$clash->ends_on->format('d M Y')}). Start the new one after it ends or cancel the old one.",
                );
            }
        });
    }

    /**
     * The promo code typed for this sale, checked against the customer and plan; null when none was typed.
     *
     * @return array{promo: \App\Models\PromoCode, price: float, discount: float, total: float}|null
     *
     * @throws PaymentException
     */
    public function promoQuote(): ?array
    {
        if ($this->membership() || ! $this->filled('promo_code')) {
            return null;
        }

        return app(PromoCodeService::class)->quote(
            $this->input('promo_code'),
            User::findOrFail($this->input('customer_id')),
            MembershipPlan::findOrFail($this->input('plan_id')),
        );
    }

    /** Inclusive end date: a 30-day plan starting on the 1st ends on the 30th. */
    public function endsOnForNewMembership(Carbon $start): Carbon
    {
        $plan = MembershipPlan::findOrFail($this->input('plan_id'));

        return $start->copy()->addDays($plan->duration_days - 1);
    }
}

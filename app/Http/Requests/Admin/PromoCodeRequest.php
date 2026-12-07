<?php

namespace App\Http\Requests\Admin;

use App\Models\PromoCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PromoCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // "summer 10" is probably a typo for SUMMER10, but guessing would create a code nobody can type: validation says so below.
        $this->merge(['code' => PromoCode::normalize($this->input('code'))]);
    }

    public function rules(): array
    {
        $type = $this->input('type');

        return [
            'code' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promo_codes', 'code')->ignore($this->route('promo_code')?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(PromoCode::TYPES))],
            'value' => array_filter(['required', 'numeric', 'gt:0', $type === PromoCode::TYPE_PERCENT ? 'max:100' : 'max:9999999']),
            'max_discount' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'plan_id' => ['nullable', 'integer', Rule::exists('membership_plans', 'id')],
            'starts_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'max_uses_per_customer' => ['required', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Use only letters, numbers, dashes and underscores, with no spaces (e.g. SUMMER10).',
            'value.max' => $this->input('type') === PromoCode::TYPE_PERCENT ? 'A percentage cannot be more than 100.' : 'That amount is too large.',
            'expires_on.after_or_equal' => 'The last day cannot be before the first day.',
        ];
    }

    /** The fixed-amount type has no "up to" cap: it is already a fixed amount. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('type') === PromoCode::TYPE_FIXED && $this->filled('max_discount')) {
                $validator->errors()->add('max_discount', 'The cap only applies to percentage codes.');
            }
        });
    }
}

<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MembershipPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** A blank trial or grace box means "none". */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'trial_days' => $this->filled('trial_days') ? $this->input('trial_days') : 0,
            'grace_days' => $this->filled('grace_days') ? $this->input('grace_days') : 0,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('membership_plans', 'name')->ignore($this->route('plan')?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'duration_days' => ['required', 'integer', 'between:1,1825'],
            'trial_days' => ['required', 'integer', 'between:0,90'],
            'grace_days' => ['required', 'integer', 'between:0,30'],
            'features' => ['nullable', 'string', 'max:2000'],
            'is_featured' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'duration_days.between' => 'Duration must be between 1 day and 5 years (1825 days).',
            'trial_days.between' => 'A free trial can be 0 to 90 days (0 means no trial).',
            'grace_days.between' => 'The grace period can be 0 to 30 days (0 means none).',
        ];
    }
}

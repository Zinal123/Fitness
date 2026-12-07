<?php

namespace App\Http\Requests;

use App\Models\FitnessProfile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Used by the customer ("my-fitness.*") and by trainers (schedules profile page).
 * Cycle fields are accepted from the customer only: it is their data to enter.
 */
class FitnessProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function byCustomer(): bool
    {
        return $this->routeIs('my-fitness.*');
    }

    /**
     * Goals are a multi-select ("goals"). The older single "goal" field still works, and the first goal picked is also saved
     * as "goal" (the main one) so everything that reads the single goal keeps working.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('goals') && ! $this->has('goal')) {
            return;
        }

        $goals = $this->has('goals') ? Arr::wrap($this->input('goals')) : [$this->input('goal')];
        $goals = array_values(array_unique(array_filter($goals, fn ($goal) => $goal !== null && $goal !== '')));

        $this->merge(['goals' => $goals, 'goal' => $goals[0] ?? null]);
    }

    public function rules(): array
    {
        $rules = [
            'goal' => ['nullable', Rule::in(array_keys(FitnessProfile::GOALS))],
            'goals' => ['nullable', 'array', 'max:'.count(FitnessProfile::GOALS)],
            'goals.*' => [Rule::in(array_keys(FitnessProfile::GOALS))],
            'experience' => ['nullable', Rule::in(array_keys(FitnessProfile::EXPERIENCE))],
            'height_cm' => ['nullable', 'integer', 'between:100,250'],
            'weight_kg' => ['nullable', 'numeric', 'between:25,300'],
            'target_weight_kg' => ['nullable', 'numeric', 'between:25,300'],
            'days_per_week' => ['nullable', 'integer', 'between:1,7'],
            'limitations' => ['nullable', 'array'],
            'limitations.*' => [Rule::in(array_keys(FitnessProfile::LIMITATIONS))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->byCustomer()) {
            $rules += [
                'tracks_cycle' => ['nullable', 'boolean'],
                'cycle_length_days' => ['nullable', 'integer', 'between:21,45'],
                'period_length_days' => ['nullable', 'integer', 'between:2,10'],
                'last_period_start' => [
                    'nullable', 'date',
                    'before_or_equal:today',
                    'after_or_equal:'.now()->subYear()->toDateString(),
                    Rule::requiredIf(fn () => $this->boolean('tracks_cycle') && ! $this->boolean('cycle_irregular')),
                ],
                'cycle_irregular' => ['nullable', 'boolean'],
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'last_period_start.required' => 'Enter the first day of your last period, or tick "my cycle is irregular".',
            'last_period_start.before_or_equal' => 'The date cannot be in the future.',
            'last_period_start.after_or_equal' => 'That date is more than a year ago. Enter your most recent period.',
            'cycle_length_days.between' => 'Cycle length must be between 21 and 45 days.',
            'period_length_days.between' => 'Period length must be between 2 and 10 days.',
        ];
    }
}

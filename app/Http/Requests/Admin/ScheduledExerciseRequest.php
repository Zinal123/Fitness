<?php

namespace App\Http\Requests\Admin;

use App\Models\ScheduledExercise;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Store: assign one exercise to one or more days ("days" array).
 * Update: change a single assignment ("day_of_week").
 */
class ScheduledExerciseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function item(): ?ScheduledExercise
    {
        $item = $this->route('item');

        return $item instanceof ScheduledExercise ? $item : null;
    }

    public function rules(): array
    {
        $item = $this->item();

        $rules = [
            // Only active exercises can be picked, except the one this item already uses.
            'exercise_id' => ['required', 'integer', Rule::exists('exercises', 'id')->where(
                fn ($q) => $q->where('is_active', true)->when($item, fn ($q) => $q->orWhere('id', $item->exercise_id))
            )],
            'sets' => ['required', 'integer', 'between:1,20'],
            'reps' => ['nullable', 'integer', 'between:1,200', 'required_without:duration_minutes'],
            'duration_minutes' => ['nullable', 'integer', 'between:1,300', 'required_without:reps'],
            'rest_seconds' => ['nullable', 'integer', 'between:0,600'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($item) {
            $rules['day_of_week'] = [
                'required', 'integer', 'between:1,7',
                Rule::unique('scheduled_exercises', 'day_of_week')
                    ->where('customer_id', $item->customer_id)
                    // The client's own copy does not block the trainer: it gives way (ScheduleAssigner::makeRoom).
                    // 0, not false: the rule turns false into an empty string, which matches no row.
                    ->where('by_member', 0)
                    ->where('exercise_id', $this->input('exercise_id'))
                    ->ignore($item->id),
            ];
            // 1 = first exercise of the day. Clamped to the end of the list by the ordering service.
            $rules['position'] = ['nullable', 'integer', 'between:1,99'];
        } else {
            $rules['days'] = ['required', 'array', 'min:1'];
            $rules['days.*'] = ['integer', 'between:1,7', 'distinct'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'days.required' => 'Pick at least one day.',
            'reps.required_without' => 'Enter reps or a duration.',
            'duration_minutes.required_without' => 'Enter reps or a duration.',
            'exercise_id.exists' => 'Please choose an active exercise.',
            'day_of_week.unique' => 'This exercise is already scheduled on that day.',
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Models\DietMeal;
use App\Models\ScheduledExercise;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A meal, from staff (on a client's diet page) or from the member (on their own plan).
 * Adding takes one or more weekdays ("days"); changing takes the one weekday ("day_of_week").
 */
class DietMealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $days = array_keys(ScheduledExercise::DAYS);

        $rules = [
            'meal_type' => ['required', Rule::in(array_keys(DietMeal::TYPES))],
            'description' => ['required', 'string', 'min:3', 'max:300'],
            'calories' => ['nullable', 'integer', 'between:0,5000'],
            'protein_g' => ['nullable', 'integer', 'between:0,1000'],
            'carbs_g' => ['nullable', 'integer', 'between:0,1000'],
            'fat_g' => ['nullable', 'integer', 'between:0,1000'],
        ];

        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['day_of_week'] = ['required', Rule::in($days)];
        } else {
            $rules['days'] = ['required', 'array', 'min:1'];
            $rules['days.*'] = [Rule::in($days)];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'days.required' => 'Choose at least one day.',
            'days.min' => 'Choose at least one day.',
            'description.required' => 'Say what to eat.',
        ];
    }
}

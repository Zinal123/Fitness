<?php

namespace App\Http\Requests\Admin;

use App\Models\Exercise;
use App\Models\FitnessProfile;
use App\Models\MuscleGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExerciseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('exercises', 'name')->ignore($this->route('exercise')?->id)],
            'muscle_group' => ['required', Rule::in(array_keys(MuscleGroup::options([$this->route('exercise')?->muscle_group])))],
            'equipment' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            // Only http(s): a "javascript:" URL would otherwise end up in a link.
            'video_url' => ['nullable', 'url:http,https', 'max:255'],
            'is_active' => ['required', 'boolean'],
            // Suitability tags that drive the trainer's exercise suggestions.
            'intensity' => ['sometimes', Rule::in(array_keys(Exercise::INTENSITIES))],
            'difficulty' => ['sometimes', Rule::in(array_keys(Exercise::DIFFICULTIES))],
            'goals' => ['nullable', 'array'],
            'goals.*' => [Rule::in(array_keys(FitnessProfile::GOALS))],
            'avoid_for' => ['nullable', 'array'],
            'avoid_for.*' => [Rule::in(array_keys(FitnessProfile::LIMITATIONS))],
        ];
    }
}

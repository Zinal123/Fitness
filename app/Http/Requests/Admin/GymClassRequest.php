<?php

namespace App\Http\Requests\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class GymClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'trainer_id' => [
                'nullable', 'integer',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $trainer = User::find($value);

                    if (! $trainer || ! $trainer->is_active || ! $trainer->hasRole(RoleName::Trainer->value)) {
                        $fail('Pick an active trainer.');
                    }
                },
            ],
            'capacity' => ['required', 'integer', 'between:1,500'],
            'duration_minutes' => ['required', 'integer', 'between:10,480'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}

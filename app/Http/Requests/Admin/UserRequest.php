<?php

namespace App\Http\Requests\Admin;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Shared by store and update. Authorization is handled by UserPolicy in the controller.
 */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The user being edited, or null when creating. */
    private function target(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }

    /** Editing your own account: role and status are locked to prevent self lock-out. */
    private function editingSelf(): bool
    {
        return $this->target()?->is($this->user()) ?? false;
    }

    public function rules(): array
    {
        $target = $this->target();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target?->id)],
            'password' => [$target ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'address' => ['nullable', 'string', 'max:500'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
            // The trainer looking after this customer; only active people holding the trainer role qualify.
            'trainer_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q
                ->whereNull('deleted_at')
                ->whereIn('id', fn ($sub) => $sub->select('model_id')->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('model_has_roles.model_type', User::class)
                    ->where('roles.name', RoleName::Trainer->value)))],
            'is_active' => [$this->editingSelf() ? 'nullable' : 'required', 'boolean'],
            'roles' => [$this->editingSelf() ? 'prohibited' : 'required', 'array', 'min:1'],
            'roles.*' => [
                'integer',
                Rule::exists('roles', 'id')->where(function ($query) {
                    // Only super admins may hand out the super-admin role.
                    if (! $this->user()->isSuperAdmin()) {
                        $query->where('name', '!=', RoleName::SuperAdmin->value);
                    }
                }),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'roles.required' => 'Please assign at least one role.',
            'roles.prohibited' => 'You cannot change your own roles.',
            'trainer_id.exists' => 'Pick someone who has the trainer role.',
            'roles.*.exists' => 'One of the selected roles is not available to you.',
        ];
    }

    /**
     * Data for UserService: a user cannot change their own role or active flag here.
     *
     * @return array<string, mixed>
     */
    public function userData(): array
    {
        $data = $this->safe()->except(['avatar', 'remove_avatar']);

        if ($this->editingSelf()) {
            unset($data['is_active'], $data['roles']);
        }

        return $data;
    }
}

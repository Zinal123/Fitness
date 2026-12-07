<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Stored as "{module}.{action}", e.g. "plans.view". */
    protected function prepareForValidation(): void
    {
        $module = strtolower(trim((string) $this->input('module')));
        $action = strtolower(trim((string) $this->input('action')));

        $this->merge([
            'module' => $module,
            'action' => $action,
            'name' => "{$module}.{$action}",
        ]);
    }

    public function rules(): array
    {
        $slug = ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'];

        return [
            'module' => $slug,
            'action' => $slug,
            'name' => [Rule::unique('permissions', 'name')->where('guard_name', 'web')->ignore($this->route('permission')?->id)],
        ];
    }

    public function messages(): array
    {
        return [
            'module.regex' => 'Use lowercase letters, numbers and underscores only, starting with a letter.',
            'action.regex' => 'Use lowercase letters, numbers and underscores only, starting with a letter.',
            'name.unique' => 'This permission already exists.',
        ];
    }
}

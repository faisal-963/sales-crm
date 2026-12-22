<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'role' => ['required', Rule::enum(Role::class)],
            'manager_id' => ['nullable', 'integer', UpdateUserRequest::activeManager()],
        ];
    }

    public function userData(): array
    {
        $data = $this->validated();

        // Only reps report to a manager.
        return ['manager_id' => $data['role'] === Role::Rep->value ? ($data['manager_id'] ?? null) : null] + $data;
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Exceptions\ConflictException;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function rules(): array
    {
        $isSelf = $this->target()->is($this->user());

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'password' => ['sometimes', 'required', 'string', Password::min(8)->letters()->numbers()],
            'manager_id' => ['sometimes', 'nullable', 'integer', self::activeManager(), Rule::notIn([$this->target()->id])],
            // An admin cannot lock themselves out.
            'role' => ['sometimes', 'required', Rule::enum(Role::class), Rule::when($isSelf, ['in:admin'])],
            'is_active' => ['sometimes', 'required', 'boolean', Rule::when($isSelf, ['accepted'])],
        ];
    }

    public function messages(): array
    {
        return [
            'role.in' => __('messages.users.own_role'),
            'is_active.accepted' => __('messages.users.own_account'),
        ];
    }

    public static function activeManager(): Exists
    {
        return Rule::exists('users', 'id')->where('role', Role::Manager->value)->where('is_active', true);
    }

    /** The changes, after checking that nobody's customers or team would be left without anyone in charge. */
    public function userData(): array
    {
        $user = $this->target();
        $data = $this->validated();
        $role = Role::from($data['role'] ?? $user->role->value);
        $deactivating = $user->is_active && array_key_exists('is_active', $data) && ! $this->boolean('is_active');

        if ($deactivating && $user->companies()->exists()) {
            throw new ConflictException(__('messages.users.owns_companies', ['name' => $user->name]));
        }

        if (($deactivating || $role !== $user->role) && $user->reports()->exists()) {
            throw new ConflictException(__('messages.users.has_team', ['name' => $user->name]));
        }

        return ($role === Role::Rep ? [] : ['manager_id' => null]) + $data;
    }

    private function target(): User
    {
        return $this->route('user');
    }
}

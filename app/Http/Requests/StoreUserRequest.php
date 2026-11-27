<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'login' => ['required', 'string', 'max:120', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'role' => ['sometimes', 'string', Rule::in([UserRole::Admin->value])],
        ];
    }
}

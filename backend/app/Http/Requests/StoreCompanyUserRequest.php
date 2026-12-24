<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\GrantablePermission;
use App\Rules\GrantableRole;
use Illuminate\Foundation\Http\FormRequest;

class StoreCompanyUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'role' => ['sometimes', 'string', 'exists:roles,name', new GrantableRole($this->user())],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['exists:permissions,name', new GrantablePermission($this->user())],
        ];
    }
}

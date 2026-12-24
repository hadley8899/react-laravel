<?php

namespace App\Http\Requests;

use App\Rules\GrantablePermission;
use App\Rules\GrantableRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $this->user()->can('update', $user) &&
            $user->company_id === $this->user()->company_id;
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => 'sometimes|string|max:255',
            'email' => [
                'sometimes',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'role' => ['sometimes', 'string', 'exists:roles,name', new GrantableRole($this->user())],
            'permissions' => 'sometimes|array',
            'permissions.*' => ['exists:permissions,name', new GrantablePermission($this->user())],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'invited', 'rejected', 'pending'])],
        ];
    }
}

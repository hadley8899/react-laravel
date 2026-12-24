<?php

namespace App\Http\Requests;

use App\Rules\GrantablePermission;
use Illuminate\Foundation\Http\FormRequest;

class AssignCompanyUserPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $this->user()->can('assignPermissions', $user) &&
            $user->company_id === $this->user()->company_id;
    }

    public function rules(): array
    {
        return [
            'permissions' => 'required|array',
            'permissions.*' => ['string', 'exists:permissions,name', new GrantablePermission($this->user())],
        ];
    }
}

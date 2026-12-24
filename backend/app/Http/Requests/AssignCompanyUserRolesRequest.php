<?php

namespace App\Http\Requests;

use App\Rules\GrantableRole;
use Illuminate\Foundation\Http\FormRequest;

class AssignCompanyUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $this->user()->can('assignRoles', $user) &&
            $user->company_id === $this->user()->company_id;
    }

    public function rules(): array
    {
        return [
            'roles' => 'required|array',
            'roles.*' => ['string', 'exists:roles,name', new GrantableRole($this->user())],
        ];
    }
}

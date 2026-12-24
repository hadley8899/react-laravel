<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class TwoFactorPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['current_password' => ['required', 'string']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['current_password.required' => 'Enter your current password.'];
    }
}

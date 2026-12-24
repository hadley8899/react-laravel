<?php

namespace App\Http\Requests\Auth;

class TwoFactorCodeRequest extends TwoFactorPasswordRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'code' => ['required', 'string', 'max:64']];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'code.required' => 'Enter your verification code.'];
    }
}

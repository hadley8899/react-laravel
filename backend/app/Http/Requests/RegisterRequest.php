<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\User;
use App\Traits\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['required_without:company_code', 'nullable', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
                // Someone joining a company does not create one, so only a new company needs its address free.
                ...($this->filled('company_code') ? [] : [Rule::unique(Company::class, 'email')->withoutTrashed()]),
            ],
            'password' => $this->passwordRules(),
            'company_code' => ['string', 'sometimes', 'exists:companies,company_code'],
            'cf_turnstile_response' => [config('services.turnstile.secret') ? 'required' : 'nullable', 'string'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isEmpty() && ! $this->passesTurnstile()) {
                $validator->errors()->add('captcha', 'Turnstile verification failed.');
            }
        });
    }

    /**
     * @throws ConnectionException
     */
    private function passesTurnstile(): bool
    {
        // Without a secret there is nothing to check: that is how local development runs.
        if (! config('services.turnstile.secret')) {
            return true;
        }

        $response = Http::asForm()->timeout(10)->post(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            [
                'secret' => config('services.turnstile.secret'),
                'response' => $this->cf_turnstile_response,
                'remoteip' => $this->ip(),
            ]
        );

        return (bool) ($response->json()['success'] ?? false);
    }
}

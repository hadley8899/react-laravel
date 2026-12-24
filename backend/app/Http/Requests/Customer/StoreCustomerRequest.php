<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreCustomerRequest extends FormRequest
{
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
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', $this->uniqueEmail()],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', 'in:Active,Inactive'],
            'total_spent' => ['sometimes', 'required', 'numeric', 'min:0'],
            'custom_variables' => ['sometimes', 'array'],
            'custom_variables.*' => ['nullable', 'string', 'max:65535'],
        ];
    }

    /** Two businesses can know the same person, so an address only has to be unique within one. */
    private function uniqueEmail(): Unique
    {
        return Rule::unique('customers', 'email')->where('company_id', $this->user()->company_id)->withoutTrashed();
    }
}

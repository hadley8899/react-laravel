<?php

namespace App\Services\PublicApi;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What each kind of item may contain. Single and batch requests share these, so an item is judged the same way
 * however it is sent. Details we do not know are refused, so a misspelt one is noticed.
 */
class ApiRules
{
    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function check(mixed $item, array $rules): array
    {
        if (! is_array($item)) {
            throw ValidationException::withMessages(['item' => ['Each item must be an object.']]);
        }
        $known = array_unique(array_map(fn (string $key): string => explode('.', $key)[0], array_keys($rules)));
        $unknown = array_diff(array_map('strval', array_keys($item)), $known);
        if ($unknown) {
            throw ValidationException::withMessages(array_fill_keys($unknown, ['We do not recognise this. Check the spelling in the documentation.']));
        }

        return Validator::make($item, $rules)->validate();
    }

    /** @return array<string, mixed> */
    public static function customer(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in(['Active', 'Inactive'])],
            'tags' => ['sometimes', 'array', 'list', 'max:50'],
            'tags.*' => ['required', 'string', 'max:255', 'distinct'],
        ];
    }

    /** @return array<string, mixed> */
    public static function customerLookup(): array
    {
        return ['email' => ['required', 'string', 'email:rfc', 'max:255']];
    }
}

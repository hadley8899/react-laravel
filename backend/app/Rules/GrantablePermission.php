<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nobody can hand out a permission they do not have themselves.
 */
class GrantablePermission implements ValidationRule
{
    public function __construct(private User $actor) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->actor->can($value)) {
            $fail('You cannot assign this permission.');
        }
    }
}

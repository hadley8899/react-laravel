<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Super Admin crosses every company, so only a Super Admin may hand it out.
 */
class GrantableRole implements ValidationRule
{
    public function __construct(private User $actor) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === User::ROLE_SUPER_ADMIN && ! $this->actor->hasRole(User::ROLE_SUPER_ADMIN)) {
            $fail('You cannot assign this role.');
        }
    }
}

<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Whether an account may be used right now. Shared by the app's sign-in, the connector's sign-in and every
 * connector request, because a connector token outlives a suspended account.
 */
class AccountAccess
{
    /**
     * @throws ValidationException
     */
    public function ensureAllowed(User $user): void
    {
        [$field, $message] = $this->denial($user) ?? [null, null];

        if ($field !== null) {
            throw ValidationException::withMessages([$field => [$message]]);
        }
    }

    /**
     * @return array{string, string}|null The field and message to show, or null when access is allowed
     */
    public function denial(User $user): ?array
    {
        if ($user->status !== 'active' || $user->email_verified_at === null) {
            return ['email', 'Your account is not active or not verified.'];
        }

        $company = $user->company;

        if ($company?->status !== 'Active') {
            return ['company', 'Your company account is not active. Please contact support.'];
        }

        if ($company->trialEnded()) {
            return ['company', 'Your free trial has ended. Please contact support to choose a plan.'];
        }

        return null;
    }
}

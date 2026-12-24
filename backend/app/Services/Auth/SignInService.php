<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The one set of sign-in rules, used by the app and by the page that connects an AI assistant.
 */
class SignInService
{
    public function __construct(private AccountAccess $access, private TwoFactorService $twoFactor) {}

    /**
     * @return User|null Null when the password is right but a two-factor code is still needed
     *
     * @throws ValidationException
     */
    public function attempt(string $email, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $code): ?User
    {
        $user = User::query()->where('email', $email)->first();

        if (! Auth::guard('web')->validate(['email' => $email, 'password' => $password]) || $user === null) {
            $this->record($user, 'failed');

            throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
        }

        $this->access->ensureAllowed($user);

        if ($user->two_factor_confirmed_at !== null) {
            if ($code === null || trim($code) === '') {
                return null;
            }

            $this->twoFactor->verifySignIn($user, trim($code));
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $this->record($user, 'success');

        return $user;
    }

    private function record(?User $user, string $result): void
    {
        $user?->loginActivity()->create([
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'success' => $result,
        ]);
    }
}

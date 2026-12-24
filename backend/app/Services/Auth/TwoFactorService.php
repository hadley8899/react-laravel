<?php

namespace App\Services\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    private const ATTEMPTS_PER_MINUTE = 5;

    private const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $totp, private UserSessionService $sessions) {}

    /**
     * @return array{secret: string, qr_code: string}
     */
    public function begin(User $authenticated, #[\SensitiveParameter] string $password): array
    {
        return $this->change($authenticated, $password, function (User $user): array {
            abort_if($user->two_factor_confirmed_at !== null, 409, 'Two-factor authentication is already enabled.');

            $secret = $this->totp->generateSecretKey();
            $uri = $this->totp->getQRCodeUrl(config('app.name'), $user->email, $secret);
            $writer = new Writer(new ImageRenderer(new RendererStyle(256, 4), new SvgImageBackEnd));
            $user->forceFill(['two_factor_secret' => $secret])->saveOrFail();

            return ['secret' => $secret, 'qr_code' => 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($uri))];
        });
    }

    /**
     * @return list<string> Recovery codes, readable only this once
     */
    public function confirm(User $authenticated, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code): array
    {
        return $this->change($authenticated, $password, function (User $user) use ($authenticated, $code): array {
            abort_if($user->two_factor_confirmed_at !== null || ! $user->two_factor_secret, 409, 'Start a new two-factor setup first.');
            $this->useCode($user, $code, false);
            $user->forceFill(['two_factor_confirmed_at' => now()]);
            $codes = $this->replaceRecoveryCodes($user);
            $this->sessions->endOthers($authenticated);

            return $codes;
        });
    }

    public function disable(User $authenticated, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code): void
    {
        $this->change($authenticated, $password, function (User $user) use ($authenticated, $code): void {
            abort_unless($user->two_factor_confirmed_at !== null, 409, 'Two-factor authentication is disabled.');
            $this->useCode($user, $code);
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_used_step' => null,
                'two_factor_recovery_codes' => null,
            ])->saveOrFail();
            $this->sessions->endOthers($authenticated);
        });
    }

    /**
     * @return list<string>
     */
    public function regenerate(User $authenticated, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code): array
    {
        return $this->change($authenticated, $password, function (User $user) use ($code): array {
            abort_unless($user->two_factor_confirmed_at !== null, 409, 'Two-factor authentication is disabled.');
            $this->useCode($user, $code);

            return $this->replaceRecoveryCodes($user);
        });
    }

    /**
     * Call only once the password has been checked, so a stranger cannot use up someone's attempts.
     */
    public function verifySignIn(User $user, #[\SensitiveParameter] string $code): void
    {
        $this->limited($user, function (User $locked) use ($user, $code): void {
            if ($locked->password !== $user->password || $locked->two_factor_confirmed_at === null) {
                throw ValidationException::withMessages(['email' => ['Your sign-in details changed. Please try again.']]);
            }

            $this->useCode($locked, $code);
        });
    }

    private function change(User $authenticated, #[\SensitiveParameter] string $password, Closure $change): mixed
    {
        return $this->limited($authenticated, function (User $user) use ($password, $change): mixed {
            if (! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['current_password' => ['The current password is incorrect.']]);
            }

            return $change($user);
        });
    }

    /**
     * Attempts are counted outside the transaction: with the database cache store, a failure would
     * otherwise roll its own count back. The row lock makes each code usable once.
     */
    private function limited(User $account, Closure $attempt): mixed
    {
        $key = 'two-factor:'.$account->id;
        abort_if(RateLimiter::tooManyAttempts($key, self::ATTEMPTS_PER_MINUTE), 429, 'Too many attempts. Try again in a minute.');
        RateLimiter::hit($key);

        $result = DB::transaction(fn () => $attempt(User::query()->lockForUpdate()->findOrFail($account->id)));
        RateLimiter::clear($key);

        return $result;
    }

    private function useCode(User $user, #[\SensitiveParameter] string $code, bool $allowRecovery = true): void
    {
        if (preg_match('/^\d{6}$/D', $code)) {
            $step = $this->totp->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_used_step ?? 0, 1);
            if ($step !== false) {
                $user->forceFill(['two_factor_last_used_step' => $step])->saveOrFail();

                return;
            }
        } elseif ($allowRecovery) {
            $codes = $user->two_factor_recovery_codes ?? [];
            $index = array_search(hash('sha256', strtolower($code)), $codes, true);
            if ($index !== false) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->saveOrFail();

                return;
            }
        }

        throw ValidationException::withMessages(['code' => ['Invalid or already used verification code.']]);
    }

    /**
     * @return list<string>
     */
    private function replaceRecoveryCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $codes[] = bin2hex(random_bytes(16));
        }
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn (string $code): string => hash('sha256', $code), $codes)])->saveOrFail();

        return $codes;
    }
}

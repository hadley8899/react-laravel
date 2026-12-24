<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use App\Services\Auth\UserSessionService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /** @var array{email: string, password: string} */
    private array $credentials;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::factory()->create(['status' => 'Active', 'plan' => 'Pro']);
        $this->user = User::factory()->create(['company_id' => $company->id, 'status' => 'active', 'password' => bcrypt('password')]);
        $this->credentials = ['email' => $this->user->email, 'password' => 'password'];
    }

    public function test_setup_single_use_codes_recovery_and_disable(): void
    {
        $password = ['current_password' => 'password'];
        $current = $this->user->createToken(UserSessionService::SESSION_TOKEN);
        $other = $this->user->createToken(UserSessionService::SESSION_TOKEN);
        $totp = new class extends Google2FA
        {
            public int $step = 1000000;

            public function getTimestamp(): int
            {
                return $this->step;
            }
        };
        $this->app->instance(Google2FA::class, $totp);

        $this->getJson('/user/two-factor')->assertUnauthorized();
        $this->withToken($current->plainTextToken);
        $this->getJson('/user/two-factor')->assertOk()->assertJsonPath('enabled', false);
        $this->postJson('/user/two-factor/setup', ['current_password' => 'wrong'])->assertUnprocessable();

        $secret = $this->postJson('/user/two-factor/setup', $password)->assertOk()->json('secret');
        $this->assertNotSame($secret, DB::table('users')->where('id', $this->user->id)->value('two_factor_secret'));
        $this->assertArrayNotHasKey('two_factor_secret', $this->user->fresh()->toArray());
        $this->login()->assertJsonStructure(['token']);

        $this->postJson('/user/two-factor/confirm', $password + ['code' => 'abcdef'])->assertUnprocessable();
        $codes = $this->postJson('/user/two-factor/confirm', $password + ['code' => $totp->getCurrentOtp($secret)])
            ->assertOk()->assertJsonCount(8, 'recovery_codes')->json('recovery_codes');
        $this->assertModelMissing($other->accessToken);
        $this->assertModelExists($current->accessToken);
        $this->assertNotContains($codes[0], $this->user->fresh()->two_factor_recovery_codes);

        Auth::forgetGuards();
        $this->getJson('/user/two-factor')->assertJsonPath('enabled', true);
        $this->postJson('/user/two-factor/setup', $password)->assertConflict();

        $this->login()->assertOk()->assertExactJson(['requires_two_factor' => true]);
        $this->login('nonsense')->assertUnprocessable();
        $this->login($totp->getCurrentOtp($secret))->assertUnprocessable();
        $totp->step++;
        $code = $totp->getCurrentOtp($secret);
        $this->login($code)->assertOk()->assertJsonStructure(['token']);
        $this->login($code)->assertUnprocessable();
        $this->login($codes[0])->assertOk()->assertJsonStructure(['token']);
        $this->login($codes[0])->assertUnprocessable();

        $newCodes = $this->postJson('/user/two-factor/recovery-codes', $password + ['code' => $codes[1]])
            ->assertOk()->assertJsonCount(8, 'recovery_codes')->json('recovery_codes');
        $this->login($codes[2])->assertUnprocessable();
        $this->postJson('/user/two-factor/disable', $password + ['code' => $newCodes[0]])->assertOk();
        $this->assertNull($this->user->fresh()->two_factor_secret);
        $this->login()->assertOk()->assertJsonStructure(['token']);
    }

    public function test_wrong_codes_are_limited_even_with_the_database_cache_store(): void
    {
        RateLimiter::swap((new \Illuminate\Cache\RateLimiter(Cache::store('database')))->for('login', fn () => Limit::none()));
        $this->enable();

        for ($i = 0; $i < 5; $i++) {
            $this->login('nonsense')->assertUnprocessable();
        }

        $this->login('nonsense')->assertTooManyRequests()->assertJsonPath('message', 'Too many attempts. Try again in a minute.');
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_a_stranger_without_the_password_cannot_use_up_the_owners_attempts(): void
    {
        $secret = $this->enable();

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/login', ['password' => 'wrong', 'code' => 'nonsense'] + $this->credentials)->assertUnprocessable();
        }

        $this->login(app(Google2FA::class)->getCurrentOtp($secret))->assertOk()->assertJsonStructure(['token']);
    }

    public function test_password_guessing_is_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/login', ['password' => 'wrong'] + $this->credentials)->assertUnprocessable();
        }

        $this->login()->assertTooManyRequests();
    }

    private function enable(): string
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $this->user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        return $secret;
    }

    private function login(?string $code = null): TestResponse
    {
        return $this->postJson('/login', array_filter($this->credentials + ['code' => $code]));
    }
}

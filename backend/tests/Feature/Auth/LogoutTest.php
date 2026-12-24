<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    private string $password = 'Secret123!';

    public function test_logout_revokes_only_the_current_session(): void
    {
        $user = $this->createActiveUser();

        $login = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ]);
        $login->assertOk()->assertJsonStructure(['token']);
        $token = $login->json('token');
        $otherToken = $user->createToken('other-session')->plainTextToken;

        $this->assertDatabaseCount('personal_access_tokens', 2);

        $logout = $this->postJson('/logout', [], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ]);
        $logout->assertOk()->assertJsonPath('message', 'Logged out successfully');

        $this->assertDatabaseCount('personal_access_tokens', 1);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/user')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($otherToken)->getJson('/user')->assertOk();
    }

    private function createActiveUser(): User
    {
        $company = Company::factory()->create(['status' => 'Active']);

        return User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    public function test_revoked_token_cannot_log_out_again(): void
    {
        $user = $this->createActiveUser();

        $login = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ]);
        $token = $login->json('token');

        $this->postJson('/logout', [], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->assertOk();

        Auth::forgetGuards();
        $second = $this->postJson('/logout', [], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ]);
        $second->assertUnauthorized();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}

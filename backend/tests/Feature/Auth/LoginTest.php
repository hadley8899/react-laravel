<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private string $password = 'secret123!';

    public function test_successful_login_returns_token_and_records_activity(): void
    {
        $company = Company::factory()->create([
            'status' => 'Active',
            'plan' => 'Free',
            'trial_ends_at' => Carbon::now()->addDay(),
        ]);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $existingToken = $user->createToken('existing-session')->plainTextToken;
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ], [
            'User-Agent' => 'PHPUnit Test Agent',
        ]);

        $response->assertOk()->assertJsonStructure(['user', 'token']);

        $this->assertEquals(2, $user->tokens()->count());
        Auth::forgetGuards();
        $this->withToken($existingToken)->getJson('/user')->assertOk();
        Auth::forgetGuards();
        $this->withToken($response->json('token'))->getJson('/user')->assertOk();

        $this->assertDatabaseHas('user_login_activity', [
            'user_id' => $user->id,
            'success' => 'success',
        ]);
    }

    public function test_login_keeps_other_browser_sessions_active(): void
    {
        $company = Company::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $firstToken = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ])->assertOk()->json('token');

        $secondToken = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ])->assertOk()->json('token');

        $this->assertNotSame($firstToken, $secondToken);
        $this->assertEquals(2, $user->tokens()->count());
        Auth::forgetGuards();
        $this->withToken($firstToken)->getJson('/user')->assertOk();
        Auth::forgetGuards();
        $this->withToken($secondToken)->getJson('/user')->assertOk();
    }

    public function test_login_fails_with_incorrect_password_and_records_failed_activity(): void
    {
        $company = Company::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The provided credentials are incorrect.');

        $this->assertDatabaseHas('user_login_activity', [
            'user_id' => $user->id,
            'success' => 'failed',
        ]);
    }

    public function test_login_fails_when_email_not_verified(): void
    {
        $company = Company::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => null,
        ]);

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Your account is not active or not verified.');

        $this->assertDatabaseCount('user_login_activity', 0);
    }

    public function test_login_fails_when_user_status_not_active(): void
    {
        $company = Company::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'pending',
            'email_verified_at' => now(),
        ]);

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Your account is not active or not verified.');
        $this->assertDatabaseCount('user_login_activity', 0);
    }

    public function test_login_fails_when_company_inactive(): void
    {
        $company = Company::factory()->create(['status' => 'Inactive']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.company.0', 'Your company account is not active. Please contact support.');
        $this->assertDatabaseCount('user_login_activity', 0);
    }

    public function test_login_fails_when_trial_expired_on_free_plan(): void
    {
        $company = Company::factory()->create([
            'status' => 'Active',
            'plan' => 'Free',
            'trial_ends_at' => Carbon::now()->subDay(),
        ]);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $response = $this->postJson('/login', [
            'email' => $user->email,
            'password' => $this->password,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors('company');
        $this->assertDatabaseCount('user_login_activity', 0);
    }

    public function test_multiple_failed_login_attempts_recorded(): void
    {
        $company = Company::factory()->create(['status' => 'Active']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'password' => bcrypt($this->password),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/login', [
                'email' => $user->email,
                'password' => 'wrong-'.$i,
            ])->assertStatus(422);
        }

        $this->assertEquals(3, $user->loginActivity()->where('success', 'failed')->count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use App\Services\Auth\UserSessionService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl(config('app.url'));
        Notification::fake();
        $this->seed(PermissionSeeder::class);
        $this->company = Company::factory()->create(['status' => 'Active']);
    }

    public function test_only_user_managers_can_reset_a_colleagues_password(): void
    {
        $admin = $this->member('Admin');

        foreach (['User', 'Manager'] as $role) {
            $this->actingAs($this->member($role), 'sanctum')
                ->postJson("/company/users/{$admin->uuid}/reset-password", ['password' => 'Changed123!'])
                ->assertForbidden();
        }

        $this->assertTrue(Hash::check('Original123!', $admin->fresh()->password));
    }

    public function test_a_company_admin_cannot_manage_a_super_admin_or_another_company(): void
    {
        $admin = $this->member('Admin');
        $super = $this->member('Super Admin');
        $outsider = User::factory()->create(['company_id' => Company::factory(), 'status' => 'active']);
        $this->actingAs($admin, 'sanctum');

        foreach ([$super, $outsider] as $target) {
            $this->postJson("/company/users/{$target->uuid}/reset-password", ['password' => 'Changed123!'])->assertForbidden();
            $this->putJson("/company/users/{$target->uuid}", ['email' => 'mine@example.test'])->assertForbidden();
            $this->putJson("/company/users/{$target->uuid}/status", ['status' => 'inactive'])->assertForbidden();
            $this->deleteJson("/company/users/{$target->uuid}")->assertForbidden();
        }
    }

    public function test_a_company_admin_cannot_hand_out_super_admin_access(): void
    {
        $admin = $this->member('Admin');
        $colleague = $this->member('User');
        $this->actingAs($admin, 'sanctum');

        foreach ([$admin, $colleague] as $target) {
            $this->putJson("/company/users/{$target->uuid}/roles", ['roles' => ['Super Admin']])->assertUnprocessable();
            $this->putJson("/company/users/{$target->uuid}", ['role' => 'Super Admin'])->assertUnprocessable();
            $this->putJson("/company/users/{$target->uuid}/permissions", ['permissions' => ['switch_companies']])->assertUnprocessable();
            $this->assertFalse($target->fresh()->hasRole('Super Admin'));
        }
        $this->postJson('/company/users', ['name' => 'New', 'email' => 'new@example.test', 'role' => 'Super Admin'])->assertUnprocessable();
        $this->assertNotContains('Super Admin', $this->getJson('/company/roles')->assertOk()->json('data'));

        $this->putJson("/company/users/{$colleague->uuid}/roles", ['roles' => ['Manager']])->assertOk();
        $this->putJson("/company/users/{$colleague->uuid}/permissions", ['permissions' => ['view_reports']])->assertOk();
    }

    public function test_changing_a_password_ends_other_sessions_and_keeps_this_one_and_api_keys(): void
    {
        $user = $this->member('User');
        [$here, $elsewhere, $apiKey] = [$this->signIn($user), $this->signIn($user), $this->apiKey($user)];

        $this->withToken($here)->postJson("/users/{$user->uuid}/change-password", [
            'current_password' => 'Original123!', 'password' => 'Changed123!', 'password_confirmation' => 'Changed123!',
        ])->assertOk();

        $this->assertSession($here, 200);
        $this->assertSession($elsewhere, 401);
        $this->assertApiKey($apiKey, 200);
    }

    public function test_reset_link_and_admin_reset_end_every_session(): void
    {
        $user = $this->member('User');
        $token = $this->signIn($user);
        $this->postJson('/reset-password', [
            'token' => Password::createToken($user), 'email' => $user->email,
            'password' => 'Changed123!', 'password_confirmation' => 'Changed123!',
        ])->assertOk();
        $this->assertSession($token, 401);

        $token = $this->signIn($user);
        $this->actingAs($this->member('Admin'), 'sanctum')
            ->postJson("/company/users/{$user->uuid}/reset-password")->assertOk();
        $this->assertSession($token, 401);
    }

    public function test_deactivating_someone_stops_their_sessions_and_blocks_their_api_keys_until_reactivated(): void
    {
        $user = $this->member('User');
        $session = $this->signIn($user);
        $apiKey = $this->apiKey($user);
        $admin = $this->member('Admin');

        $this->actingAs($admin, 'sanctum')->putJson("/company/users/{$user->uuid}/status", ['status' => 'inactive'])->assertOk();
        $this->assertSession($session, 401);
        $this->assertApiKey($apiKey, 403);

        $this->actingAs($admin, 'sanctum')->putJson("/company/users/{$user->uuid}/status", ['status' => 'active'])->assertOk();
        $this->assertSession($session, 401);
        $this->assertApiKey($apiKey, 200);
    }

    public function test_an_api_key_cannot_be_used_as_a_sign_in(): void
    {
        $this->assertSession($this->apiKey($this->member('Admin')), 401);
    }

    private function apiKey(User $user): string
    {
        $key = $user->createToken('Key', ['customers:read']);
        $key->accessToken->forceFill(['company_id' => $user->company_id])->save();

        return $key->plainTextToken;
    }

    private function assertApiKey(string $key, int $status): void
    {
        Auth::forgetGuards();
        $this->withToken($key)->getJson(config('public_api.url').'/v1/account')->assertStatus($status);
        Auth::forgetGuards();
        $this->flushHeaders();
    }

    private function member(string $role): User
    {
        $user = User::factory()->create([
            'company_id' => $this->company->id, 'status' => 'active', 'password' => Hash::make('Original123!'),
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function signIn(User $user): string
    {
        return $user->createToken(UserSessionService::SESSION_TOKEN)->plainTextToken;
    }

    private function assertSession(string $token, int $status): void
    {
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/user')->assertStatus($status);
        Auth::forgetGuards();
        $this->flushHeaders();
    }
}

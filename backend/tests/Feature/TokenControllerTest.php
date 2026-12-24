<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TokenControllerTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(array $overrides = []): Company
    {
        return Company::factory()->create(array_merge(['status' => 'Active'], $overrides));
    }

    private function makeUser(Company $company, array $permissions = []): User
    {
        $user = User::factory()->create([
            'company_id' => $company->id,
            'status' => 'active',
            'email_verified_at' => now(),
            'password' => bcrypt('Password123!'),
        ]);
        foreach ($permissions as $perm) {
            $this->ensurePermission($perm);
            if (! $user->hasPermissionTo($perm)) {
                $user->givePermissionTo($perm);
            }
        }

        return $user;
    }

    private function ensurePermission(string $name): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    private function authenticate(User $user): void
    {
        $this->actingAs($user, 'sanctum');
    }

    public function test_index_lists_only_current_user_tokens(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company);
        $other = $this->makeUser($company);
        $this->authenticate($user);
        $user->createToken('auth-token');

        // Create tokens for both users
        $user->createToken('Mine 1', ['customers:read']);
        $user->createToken('Mine 2', ['customers:write']);
        $other->createToken('Theirs', ['customers:read']);

        $resp = $this->getJson('/tokens');
        $resp->assertOk();
        $names = collect($resp->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Mine 1'));
        $this->assertTrue($names->contains('Mine 2'));
        $this->assertFalse($names->contains('Theirs'));
        $this->assertFalse($names->contains('auth-token'), 'A sign-in is not an API key.');
    }

    public function test_store_creates_token_when_authorized(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company, ['create_api_tokens']);
        $this->authenticate($user);

        $resp = $this->postJson('/tokens', ['name' => 'API Key', 'ttl_days' => 7, 'abilities' => ['customers:write']]);
        $resp->assertStatus(201)
            ->assertJsonStructure(['token', 'meta' => ['id', 'name', 'abilities', 'created_at', 'expires_at']])
            ->assertJsonPath('meta.name', 'API Key');

        $this->assertDatabaseHas('personal_access_tokens', [
            'name' => 'API Key',
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'company_id' => $company->id,
        ]);

        foreach ([[], ['*'], ['customers:write', '*'], ['everything']] as $abilities) {
            $this->postJson('/tokens', ['name' => 'Bad', 'abilities' => $abilities])->assertUnprocessable();
        }
    }

    public function test_store_requires_permission(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company); // no permission
        $this->ensurePermission('create_api_tokens');
        $this->authenticate($user);

        $this->postJson('/tokens', ['name' => 'Not Allowed'])->assertStatus(403);
    }

    public function test_destroy_revokes_own_token(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company);
        $this->authenticate($user);

        $user->createToken('Temp');
        $token = PersonalAccessToken::where('tokenable_type', User::class)
            ->where('tokenable_id', $user->id)
            ->orderByDesc('id')
            ->first();

        $this->deleteJson('/tokens/'.$token->id)
            ->assertOk()
            ->assertJsonPath('message', 'Token revoked');

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_destroy_forbidden_for_other_users_token(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company);
        $other = $this->makeUser($company);
        $this->authenticate($user);

        $other->createToken('Other Token');
        $othersToken = PersonalAccessToken::where('tokenable_type', User::class)
            ->where('tokenable_id', $other->id)
            ->orderByDesc('id')
            ->first();

        $this->deleteJson('/tokens/'.$othersToken->id)->assertStatus(403);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $othersToken->id]);
    }
}

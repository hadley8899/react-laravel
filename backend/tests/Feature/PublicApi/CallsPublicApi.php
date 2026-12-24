<?php

namespace Tests\Feature\PublicApi;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

trait CallsPublicApi
{
    protected Company $company;

    protected User $user;

    protected string $apiKey;

    protected function setUp(): void
    {
        parent::setUp();
        // Paths in tests follow the last address called, so keep them on the app's.
        URL::forceRootUrl(config('app.url'));
        $this->seed(PermissionSeeder::class);
        $this->company = Company::factory()->create(['status' => 'Active', 'name' => 'Paper & Pine']);
        $this->user = User::factory()->create(['company_id' => $this->company->id, 'status' => 'active', 'email_verified_at' => now()]);
        $this->user->assignRole('Admin');
        $this->apiKey = $this->key();
    }

    /**
     * @param  array<int, string>|null  $abilities
     */
    protected function key(?array $abilities = null, ?User $user = null): string
    {
        $user ??= $this->user;
        $created = $user->createToken('Webstore', $abilities ?? array_keys(config('public_api.abilities')));
        $created->accessToken->forceFill(['company_id' => $user->company_id])->save();

        return $created->plainTextToken;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function send(string $path, array $body = [], ?string $key = null, string $method = 'POST'): TestResponse
    {
        return $this->json($method, config('public_api.url').'/v1'.$path, $body, ['Authorization' => 'Bearer '.($key ?? $this->apiKey)]);
    }
}

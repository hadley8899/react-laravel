<?php

namespace Tests\Feature\PublicApi;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicApiAccessTest extends TestCase
{
    use CallsPublicApi, RefreshDatabase;

    public function test_the_app_and_the_api_do_not_answer_on_each_others_address(): void
    {
        foreach (['/user', '/customers', '/login', '/up', '/v2/account'] as $path) {
            $this->getJson(config('public_api.url').$path)->assertNotFound()->assertJsonPath('error.code', 'not_found');
        }
        $this->getJson('/v1/account')->assertNotFound();
        $this->getJson('/openapi.json')->assertNotFound();
    }

    public function test_a_sign_in_is_not_an_api_key(): void
    {
        $this->send('/account', [], $this->user->createToken('auth-token')->plainTextToken, 'GET')
            ->assertUnauthorized()->assertJsonPath('error.code', 'invalid_key');
    }

    public function test_a_key_only_does_what_it_and_its_owner_may(): void
    {
        $this->send('/customers', ['email' => 'a@example.com'], $this->key(['customers:read']))
            ->assertForbidden()->assertJsonPath('error.code', 'key_not_allowed');

        $limited = User::factory()->create(['company_id' => $this->company->id, 'status' => 'active', 'email_verified_at' => now()]);
        $this->send('/customers', ['email' => 'a@example.com'], $this->key(null, $limited))
            ->assertForbidden()->assertJsonPath('error.code', 'owner_not_allowed');
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_a_key_stops_with_its_end_date_account_trial_or_a_move_to_another_business(): void
    {
        $this->user->tokens()->update(['expires_at' => now()->subMinute()]);
        $this->send('/account', [], null, 'GET')->assertUnauthorized()->assertJsonPath('error.code', 'expired_key');
        $this->user->tokens()->update(['expires_at' => null]);

        $this->company->update(['plan' => 'Free', 'trial_ends_at' => now()->subDay()]);
        $this->send('/account', [], null, 'GET')->assertForbidden()->assertJsonPath('error.code', 'account_not_active');
        $this->company->update(['trial_ends_at' => null]);

        $this->user->update(['status' => 'inactive']);
        $this->send('/account', [], null, 'GET')->assertForbidden()->assertJsonPath('error.code', 'account_not_active');
        $this->user->update(['status' => 'active']);

        $this->user->forceFill(['company_id' => Company::factory()->create(['status' => 'Active'])->id])->save();
        $this->send('/account', [], null, 'GET')->assertForbidden()->assertJsonPath('error.code', 'key_owner_moved');
    }

    public function test_another_businesss_records_look_missing(): void
    {
        $theirs = Customer::factory()->create(['company_id' => Company::factory()->create()->id, 'email' => 'them@example.com']);

        $this->send("/customers/{$theirs->uuid}", [], null, 'GET')->assertNotFound()->assertJsonPath('error.code', 'customer_not_found');
        $this->send('/customers/lookup', ['email' => 'them@example.com'])->assertNotFound();
        $this->send('/customers', ['email' => 'them@example.com', 'first_name' => 'Mine', 'last_name' => 'Too'])->assertCreated();
        $this->assertNotSame('Mine', $theirs->fresh()->first_name);
    }

    public function test_bad_requests_get_clear_errors(): void
    {
        $headers = ['HTTP_AUTHORIZATION' => 'Bearer '.$this->apiKey];
        $url = config('public_api.url').'/v1/customers';
        $this->call('POST', $url, ['email' => 'a@example.com'], [], [], $headers)->assertStatus(415)->assertJsonPath('error.code', 'json_required');
        $this->call('POST', $url, [], [], [], $headers + ['CONTENT_TYPE' => 'application/json'], '{oops')->assertStatus(400)->assertJsonPath('error.code', 'invalid_json');
        $this->send('/customers', [], null, 'DELETE')->assertStatus(405)->assertJsonPath('error.code', 'method_not_allowed');
        $this->send('/customers', ['email' => 'a@example.com', 'phoen' => '1'])->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_request')->assertJsonStructure(['error' => ['fields' => ['phoen']], 'request_id']);
    }

    public function test_requests_are_limited_for_each_key(): void
    {
        config(['public_api.requests_per_minute' => 2]);
        $this->send('/account', [], null, 'GET')->assertOk();
        $this->send('/account', [], null, 'GET')->assertOk();
        $response = $this->send('/account', [], null, 'GET')->assertTooManyRequests()->assertJsonPath('error.code', 'rate_limited');
        $this->assertNotNull($response->headers->get('Retry-After'));
        $this->send('/account', [], $this->key(), 'GET')->assertOk();
    }
}

<?php

namespace Tests\Feature\PublicApi;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Checking a key, which used to be /public/v1/ping. */
class PublicPingTest extends TestCase
{
    use CallsPublicApi, RefreshDatabase;

    public function test_an_api_key_is_required(): void
    {
        $this->getJson(config('public_api.url').'/v1/account')
            ->assertUnauthorized()->assertJsonPath('error.code', 'missing_key');
    }

    public function test_a_wrong_api_key_is_rejected(): void
    {
        $this->getJson(config('public_api.url').'/v1/account', ['X-Api-Key' => 'invalid-key'])
            ->assertUnauthorized()->assertJsonPath('error.code', 'invalid_key');
    }

    public function test_a_working_key_shows_its_business_in_either_header(): void
    {
        $key = $this->key();

        foreach (['X-Api-Key' => $key, 'Authorization' => "Bearer {$key}"] as $header => $value) {
            $response = $this->getJson(config('public_api.url').'/v1/account', [$header => $value])->assertOk()
                ->assertJsonPath('data.business', $this->company->name)
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->assertStringStartsWith('req_', $response->headers->get('X-Request-Id'));
            $this->flushHeaders();
        }
        $this->assertNotNull($this->user->tokens()->latest('id')->first()->last_used_at);
    }
}

<?php

namespace Tests\Feature\PublicApi;

use App\Services\PublicApi\ApiReference;
use App\Services\PublicApi\ApiRules;
use App\Services\PublicApi\OpenApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The documentation is only useful if it is true, so every example in it is sent to the real API. */
class PublicApiReferenceTest extends TestCase
{
    use CallsPublicApi, RefreshDatabase;

    public function test_every_example_works_and_gets_the_response_we_show(): void
    {
        $this->travelTo('2026-12-23 12:00:00');
        $ids = [];
        $endpoints = ApiReference::endpoints();

        foreach ($endpoints as $endpoint) {
            $path = str_replace('/v1', '', $endpoint['path']);
            if (isset($endpoint['example_id'])) {
                $path = str_replace('{id}', $ids[$endpoint['example_id']], $path);
            }
            $response = $this->send($path, $endpoint['body'] ?? [], $endpoint['ability'] ? $this->key([$endpoint['ability']]) : null, $endpoint['method']);

            $response->assertStatus($endpoint['status']);
            $this->assertSame($this->shape($endpoint['response']), $this->shape($response->json()), $endpoint['id']);
            foreach (['result', 'summary', 'results.1.error', 'data.status', 'data.tags'] as $same) {
                $this->assertEquals(data_get($endpoint['response'], $same), $response->json($same), "{$endpoint['id']}: {$same}");
            }
            if (is_string($id = data_get($endpoint['response'], 'data.id'))) {
                $ids[$id] = $response->json('data.id');
            }
        }
    }

    public function test_every_address_and_detail_is_documented(): void
    {
        $documented = collect(ApiReference::endpoints())->map(fn (array $endpoint): string => $endpoint['method'].' '.ltrim($endpoint['path'], '/'))->sort()->values()->all();
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => $route->getDomain() === config('public_api.host') && str_starts_with($route->uri(), 'v1/'))
            ->map(fn ($route): string => $route->methods()[0].' '.$route->uri())->sort()->values()->all();
        $this->assertSame($routes, $documented);

        $rules = ['save-customer' => ApiRules::customer(), 'look-up-customer' => ApiRules::customerLookup()];
        $endpoints = collect(ApiReference::endpoints())->keyBy('id');
        foreach ($rules as $id => $rule) {
            $accepted = collect(array_keys($rule))->map(fn (string $key): string => str_replace('.*', '[]', $key))->reject(fn (string $key): bool => str_ends_with($key, '[]') || $key === 'fields[]')->sort()->values()->all();
            $this->assertSame($accepted, collect($endpoints[$id]['details'])->pluck(0)->sort()->values()->all(), $id);
        }
    }

    public function test_every_error_code_is_documented(): void
    {
        $files = [...glob(app_path('Services/PublicApi/*.php')), ...glob(app_path('Http/Controllers/PublicApi/*.php')), app_path('Http/Middleware/PublicApiAuth.php'), app_path('Http/Middleware/EnsurePublicApiJson.php')];
        $source = implode('', array_map(file_get_contents(...), $files));
        preg_match_all("/(?:new ApiException\(|'code' => )'([a-z_]+)'/", $source, $found);

        $this->assertEqualsCanonicalizing(array_values(array_unique($found[1])), array_column(ApiReference::errors(), 1));
    }

    public function test_the_documentation_page_and_openapi_file_open(): void
    {
        $page = $this->get(config('public_api.url').'/')->assertOk()->assertSee('Quick start');
        foreach (ApiReference::endpoints() as $endpoint) {
            $page->assertSee('id="'.$endpoint['id'].'"', false);
        }

        $file = $this->getJson(config('public_api.url').'/openapi.json')->assertOk()->assertJsonPath('openapi', '3.1.0')->json();
        $this->assertSame(OpenApi::document()['servers'], $file['servers']);
        $customer = $file['paths']['/v1/customers']['post']['requestBody']['content']['application/json']['schema'];
        $this->assertSame(['email'], $customer['required']);
        $this->assertArrayHasKey('/v1/customers/batch', $file['paths']);
    }

    /** The names of everything in a response, without its values. */
    private function shape(mixed $value): mixed
    {
        if (! is_array($value)) {
            return null;
        }

        return array_map($this->shape(...), $value);
    }
}

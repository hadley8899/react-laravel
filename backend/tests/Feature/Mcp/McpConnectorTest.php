<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\AppServer;
use App\Mcp\Tools;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use App\Services\Auth\UserSessionService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\ClientRepository;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class McpConnectorTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private const VERIFIER = 'a-code-verifier-that-is-at-least-forty-three-characters-long';

    private static ?array $keys = null;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$keys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            openssl_pkey_export($key, $private);
            self::$keys = [$private, openssl_pkey_get_details($key)['key']];
        }
        config(['passport.private_key' => self::$keys[0], 'passport.public_key' => self::$keys[1]]);

        $this->seed(PermissionSeeder::class);
        $this->user = $this->member('Admin');
    }

    public function test_the_whole_sign_in_works_beside_sanctum_and_neither_token_opens_the_other_door(): void
    {
        $tokens = $this->connect($this->user);
        $this->rpc($tokens['access_token'], 'tools/list')->assertOk()->assertJsonCount(2, 'result.tools');
        $this->rpc($tokens['access_token'], 'tools/call', ['name' => 'list-customers', 'arguments' => (object) []])
            ->assertOk()->assertJsonPath('result.isError', false);

        $this->freshRequest();
        $this->withToken($tokens['access_token'])->getJson('/user')->assertUnauthorized();
        $this->freshRequest();
        $this->withToken($tokens['access_token'])->getJson('/customers')->assertUnauthorized();

        $sanctum = $this->user->createToken(UserSessionService::SESSION_TOKEN)->plainTextToken;
        $this->rpc($sanctum, 'tools/list')->assertUnauthorized();
        $this->freshRequest();
        $this->withToken($sanctum)->getJson('/user')->assertOk();
    }

    public function test_a_suspended_account_or_expired_trial_stops_an_existing_connection(): void
    {
        $token = $this->connect($this->user)['access_token'];

        foreach ([
            [$this->user, ['status' => 'inactive'], ['status' => 'active']],
            [$this->user->company, ['status' => 'Inactive'], ['status' => 'Active']],
            [$this->user->company, ['plan' => 'Free', 'trial_ends_at' => now()->subDay()], ['plan' => 'Pro']],
        ] as [$model, $blocked, $allowed]) {
            $model->forceFill($blocked)->save();
            $this->rpc($token, 'tools/list')->assertForbidden();
            $model->forceFill($allowed)->save();
            $this->rpc($token, 'tools/list')->assertOk();
        }
    }

    public function test_changing_the_password_disconnects_assistants_and_their_refresh_tokens(): void
    {
        $tokens = $this->connect($this->user);

        $this->freshRequest();
        $this->actingAs($this->user, 'sanctum')->postJson("/users/{$this->user->uuid}/change-password", [
            'current_password' => 'password', 'password' => 'Changed123!', 'password_confirmation' => 'Changed123!',
        ])->assertOk();

        $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
        $this->refresh($tokens)->assertStatus(400);
    }

    public function test_someone_can_see_and_disconnect_only_their_own_assistants(): void
    {
        $tokens = $this->connect($this->user);
        $this->freshRequest();
        $id = $this->actingAs($this->user, 'sanctum')->getJson('/connected-assistants')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Claude')->json('data.0.id');

        $colleague = $this->member('Admin', $this->user->company);
        $this->actingAs($colleague, 'sanctum')->getJson('/connected-assistants')->assertJsonCount(0, 'data');
        $this->deleteJson("/connected-assistants/{$id}")->assertNotFound();
        $this->rpc($tokens['access_token'], 'tools/list')->assertOk();

        $this->freshRequest();
        $this->actingAs($this->user, 'sanctum')->deleteJson("/connected-assistants/{$id}")->assertOk();
        $this->getJson('/connected-assistants')->assertJsonCount(0, 'data');
        $this->rpc($tokens['access_token'], 'tools/list')->assertUnauthorized();
        $this->refresh($tokens)->assertStatus(400);
    }

    public function test_an_assistant_stays_listed_while_only_its_refresh_token_is_live(): void
    {
        $tokens = $this->connect($this->user);
        $this->travel(2)->days();
        $this->artisan('passport:purge', ['--hours' => 768])->assertSuccessful();

        $this->freshRequest();
        $this->actingAs($this->user, 'sanctum')->getJson('/connected-assistants')->assertJsonCount(1, 'data');
        $this->refresh($tokens)->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);
    }

    public function test_a_token_without_the_connector_scope_is_refused(): void
    {
        $token = $this->connect($this->user, scope: '')['access_token'];

        $this->rpc($token, 'tools/list')->assertForbidden();
    }

    public function test_sign_in_page_applies_the_account_rules_and_two_factor(): void
    {
        $credentials = ['email' => $this->user->email, 'password' => 'password'];

        $this->user->forceFill(['status' => 'inactive'])->save();
        $this->post('/oauth/login', $credentials)->assertSessionHasErrors('email');
        $this->user->forceFill(['status' => 'active'])->save();
        $this->user->company->forceFill(['status' => 'Inactive'])->save();
        $this->post('/oauth/login', $credentials)->assertSessionHasErrors('company');
        $this->user->company->forceFill(['status' => 'Active'])->save();
        $this->post('/oauth/login', ['password' => 'wrong'] + $credentials)->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $secret = app(Google2FA::class)->generateSecretKey();
        $this->user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $this->post('/oauth/login', $credentials)->assertSessionHasErrors('code');
        $this->post('/oauth/login', $credentials + ['code' => 'nonsense'])->assertSessionHasErrors('code');
        $this->assertGuest('web');
        $this->post('/oauth/login', $credentials + ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user, 'web');
    }

    public function test_a_browser_left_on_the_approval_page_is_signed_out_when_the_account_changes(): void
    {
        foreach ([['password' => bcrypt('something-else')], ['status' => 'inactive']] as $change) {
            $this->user->forceFill(['password' => bcrypt('password'), 'status' => 'active'])->save();
            $this->post('/oauth/login', ['email' => $this->user->email, 'password' => 'password'])->assertSessionHasNoErrors();
            $this->user->forceFill($change)->save();

            $this->get('/oauth/authorize')->assertRedirect(route('login'));
            $this->assertGuest('web');
        }
    }

    public function test_signed_out_responses_suit_browsers_and_clients_whatever_they_accept(): void
    {
        $this->get('/oauth/authorize?'.$this->authorizeQuery($this->client()))->assertRedirect(route('login'));
        $this->get('/oauth/login')->assertOk()->assertHeader('X-Frame-Options', 'DENY');
        $this->get('/user')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');

        $response = $this->post('/mcp')->assertUnauthorized();
        $this->assertStringContainsString('oauth-protected-resource/mcp', (string) $response->headers->get('WWW-Authenticate'));
    }

    public function test_registration_only_allows_listed_redirect_addresses(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'Bad', 'redirect_uris' => ['https://evil.example/cb']])->assertStatus(400);
        $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => ['https://chatgpt.com/connector/cb']])->assertCreated();
    }

    public function test_the_server_uses_the_apps_name(): void
    {
        config(['app.name' => 'Garden Centre']);
        $token = $this->connect($this->user)['access_token'];

        $this->rpc($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'Test', 'version' => '1']])
            ->assertOk()->assertJsonPath('result.serverInfo.name', 'Garden Centre');
    }

    public function test_tools_return_only_the_companys_customers(): void
    {
        $ours = Customer::factory()->create(['company_id' => $this->user->company_id, 'first_name' => 'Spring', 'last_name' => 'Taylor']);
        $theirs = Customer::factory()->create(['first_name' => 'Secret', 'last_name' => 'Person']);
        $server = AppServer::actingAs($this->user, 'mcp');

        $server->tool(Tools\ListCustomers::class, ['search' => 'spring'])->assertOk()->assertSee([$ours->uuid, '"total":1']);
        $server->tool(Tools\ListCustomers::class, ['search' => '%'])->assertOk()->assertSee('"total":0');
        $server->tool(Tools\ListCustomers::class)->assertOk()->assertDontSee('Secret');
        $server->tool(Tools\GetCustomer::class, ['customer' => $ours->uuid])->assertOk()->assertSee($ours->email);
        $server->tool(Tools\GetCustomer::class, ['customer' => $theirs->uuid])->assertSee('was not found')->assertDontSee('Secret');
    }

    public function test_tools_follow_the_persons_permissions(): void
    {
        $customer = Customer::factory()->create(['company_id' => $this->user->company_id, 'first_name' => 'Spring']);
        $server = AppServer::actingAs($this->member(null, $this->user->company), 'mcp');

        $server->tool(Tools\ListCustomers::class)->assertSee('role does not allow this')->assertDontSee('Spring');
        $server->tool(Tools\GetCustomer::class, ['customer' => $customer->uuid])->assertSee('role does not allow this')->assertDontSee('Spring');
    }

    public function test_lists_are_paged(): void
    {
        Customer::factory()->count(26)->sequence(fn ($sequence) => ['first_name' => sprintf('Person %02d', $sequence->index + 1)])->create(['company_id' => $this->user->company_id]);
        $server = AppServer::actingAs($this->user, 'mcp');

        $server->tool(Tools\ListCustomers::class)->assertSee(['"total":26', '"has_more":true'])->assertDontSee('Person 26');
        $server->tool(Tools\ListCustomers::class, ['page' => 2])->assertSee(['Person 26', '"has_more":false']);
    }

    private function member(?string $role, ?Company $company = null): User
    {
        $user = User::factory()->create([
            'company_id' => $company?->id ?? Company::factory()->create(['status' => 'Active', 'plan' => 'Pro'])->id,
            'status' => 'active',
            'password' => bcrypt('password'),
        ]);

        return $role === null ? $user : $user->assignRole($role);
    }

    private function client(): string
    {
        return (string) app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', [self::REDIRECT], false)->getKey();
    }

    private function authorizeQuery(string $client, string $scope = 'mcp:use'): string
    {
        return http_build_query([
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'scope' => $scope, 'state' => 'state',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * Signs in and approves the way a browser does, then swaps the code for tokens the way an assistant does.
     *
     * @return array{access_token: string, refresh_token: string, client: string}
     */
    private function connect(User $user, string $scope = 'mcp:use'): array
    {
        $client = $this->client();
        $authorize = '/oauth/authorize?'.$this->authorizeQuery($client, $scope);

        $this->get($authorize)->assertRedirect(route('login'));
        $this->post('/oauth/login', ['email' => $user->email, 'password' => 'password'])->assertRedirectContains('/oauth/authorize');
        $this->get($authorize)->assertOk()->assertSee($user->email)->assertSee('Claude');
        $redirect = $this->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirectContains(self::REDIRECT);
        parse_str((string) parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);

        $tokens = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT,
            'code' => $query['code'], 'code_verifier' => self::VERIFIER,
        ])->assertOk()->json();

        return $tokens + ['client' => $client];
    }

    private function refresh(array $tokens): TestResponse
    {
        $this->freshRequest();

        return $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $tokens['client'], 'refresh_token' => $tokens['refresh_token']]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function rpc(string $token, string $method, array $params = []): TestResponse
    {
        $this->freshRequest();

        return $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
    }

    /**
     * Guards remember their user between test requests, which real requests never do.
     */
    private function freshRequest(): void
    {
        $this->flushSession();
        $this->flushHeaders();
        Auth::forgetGuards();
        Auth::shouldUse('web');
    }
}

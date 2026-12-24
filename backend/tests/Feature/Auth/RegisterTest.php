<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use App\Notifications\NewUserRegistered;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        config(['services.turnstile.secret' => 'test-secret']);
    }

    public function test_register_creates_company_and_admin_user_and_dispatches_event(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Event::fake([Registered::class]);
        $payload = [
            'name' => 'Alice Example',
            'email' => 'alice@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'company_name' => 'Acme Widgets',
            'cf_turnstile_response' => 'dummy-token',
        ];
        $response = $this->postJson('/register', $payload);
        if ($response->status() !== 201) {
            $this->fail('Register failed with status '.$response->status().' body: '.$response->getContent());
        }
        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Company created'));

        $this->assertDatabaseHas('companies', [
            'email' => 'alice@example.com',
            'name' => 'Acme Widgets',
        ]);

        $user = User::where('email', 'alice@example.com')->first();
        $this->assertNotNull($user);
        $this->assertEquals('active', $user->status);
        $this->assertTrue($user->hasRole('Admin'));

        Event::assertDispatched(Registered::class, 1);

        $company = $user->company;
        $this->assertSame(8, $company->variables()->count(), 'A new company starts with its default variables.');
    }

    public function test_register_with_existing_company_code_creates_pending_user(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Notification::fake();
        $company = Company::factory()->create();
        [$admin, $member] = User::factory()->count(2)->for($company)->create();
        $admin->assignRole('Admin');
        $member->assignRole('User');

        $payload = [
            'name' => 'Bob Joiner',
            'email' => 'bob@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'company_code' => $company->company_code,
            'cf_turnstile_response' => 'dummy-token',
        ];

        $response = $this->postJson('/register', $payload);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('company_code', $company->company_code)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Registration submitted'));

        $user = User::where('email', 'bob@example.com')->first();
        $this->assertNotNull($user);
        $this->assertEquals('pending', $user->status);
        $this->assertTrue($user->hasRole('User'));
        Notification::assertSentTo($admin, NewUserRegistered::class);
        Notification::assertNotSentTo($member, NewUserRegistered::class);
    }

    public function test_register_reuses_email_from_soft_deleted_company(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $existing = Company::factory()->create(['email' => 'dana@example.com']);
        $existing->delete();

        $payload = [
            'name' => 'Dana Example',
            'email' => 'dana@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'company_name' => 'Dana Widgets',
            'cf_turnstile_response' => 'dummy-token',
        ];

        $response = $this->postJson('/register', $payload);

        $response->assertCreated()->assertJsonPath('success', true);
        $this->assertDatabaseHas('companies', [
            'email' => 'dana@example.com',
            'name' => 'Dana Widgets',
            'deleted_at' => null,
        ]);
    }

    public function test_register_fails_with_taken_active_company_email(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Company::factory()->create(['email' => 'erin@example.com']);

        $payload = [
            'name' => 'Erin Example',
            'email' => 'erin@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'company_name' => 'Erin Widgets',
            'cf_turnstile_response' => 'dummy-token',
        ];

        $response = $this->postJson('/register', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_register_fails_with_invalid_captcha(): void
    {
        Http::fake(['*' => Http::response(['success' => false], 200)]);

        $payload = [
            'name' => 'Charlie',
            'email' => 'charlie@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'company_name' => 'Charlie Co',
            'cf_turnstile_response' => 'bad-token',
        ];

        $response = $this->postJson('/register', $payload);
        $response->assertStatus(422)
            ->assertJsonPath('errors.captcha.0', 'Turnstile verification failed.');
    }

    public function test_the_captcha_is_skipped_until_it_is_set_up(): void
    {
        config(['services.turnstile.secret' => null]);
        Http::fake();

        $this->postJson('/register', [
            'name' => 'Fay', 'email' => 'fay@example.com', 'company_name' => 'Fay Co',
            'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
        ])->assertCreated();
        Http::assertNothingSent();
    }

    public function test_an_email_address_is_only_verified_by_the_signed_link(): void
    {
        $user = User::factory()->unverified()->create();
        $details = ['id' => $user->id, 'hash' => sha1($user->email)];

        $this->get("/email/verify/{$details['id']}/{$details['hash']}")->assertRedirectContains('verified=0');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), $details))->assertRedirectContains('verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
}

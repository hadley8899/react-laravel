<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\CustomResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'forgot@example.com',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $resp = $this->postJson('/forgot-password', ['email' => 'forgot@example.com']);
        $resp->assertOk()->assertJsonPath('message', 'If that address has an account, we have emailed it a link.');

        Notification::assertSentTo($user, CustomResetPassword::class);
    }

    public function test_an_unknown_address_gets_the_same_answer(): void
    {
        Notification::fake();

        $this->postJson('/forgot-password', ['email' => 'unknown@example.com'])
            ->assertOk()->assertJsonPath('message', 'If that address has an account, we have emailed it a link.');
        Notification::assertNothingSent();
    }
}

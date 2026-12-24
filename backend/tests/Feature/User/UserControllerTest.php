<?php

namespace Tests\Feature\User;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_own_profile(): void
    {
        $user = $this->makeActiveUser();
        $this->actingAs($user, 'sanctum');

        $resp = $this->putJson('/users/'.$user->uuid, [
            'name' => 'New Name',
            'email' => 'new.email@example.com',
        ]);
        $resp->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.email', 'new.email@example.com');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New Name',
            'email' => 'new.email@example.com',
        ]);
    }

    /* -------------------- update -------------------- */

    private function makeActiveUser(array $overrides = []): User
    {
        $company = Company::factory()->create(['status' => 'Active']);

        return User::factory()->create(array_merge([
            'company_id' => $company->id,
            'status' => 'active',
            'email_verified_at' => now(),
            'password' => bcrypt('Password123!'),
        ], $overrides));
    }

    public function test_user_update_rejects_duplicate_email(): void
    {
        $user = $this->makeActiveUser(['email' => 'original@example.com']);
        $other = $this->makeActiveUser(['email' => 'taken@example.com']);
        $this->actingAs($user, 'sanctum');

        $resp = $this->putJson('/users/'.$user->uuid, [
            'email' => 'taken@example.com',
        ]);
        $resp->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');
    }

    public function test_user_cannot_update_another_users_profile(): void
    {
        $user = $this->makeActiveUser();
        $other = $this->makeActiveUser();
        $this->actingAs($user, 'sanctum');

        $resp = $this->putJson('/users/'.$other->uuid, [
            'name' => 'Hacked',
        ]);
        $resp->assertStatus(403);
        $this->assertDatabaseMissing('users', [
            'id' => $other->id,
            'name' => 'Hacked',
        ]);
    }

    public function test_user_can_upload_avatar(): void
    {
        Storage::fake('public');
        $user = $this->makeActiveUser();
        $this->actingAs($user, 'sanctum');

        $file = UploadedFile::fake()->image('avatar.jpg', 300, 300);
        $resp = $this->putJson('/users/'.$user->uuid, [
            'avatar' => $file,
        ]);
        $resp->assertOk();
        $path = $resp->json('data.avatar_url');
        $this->assertNotNull($path);
    }

    /* -------------------- change password -------------------- */
    public function test_user_can_change_password(): void
    {
        $user = $this->makeActiveUser(['password' => bcrypt('OldPass123!')]);
        $this->actingAs($user, 'sanctum');

        $resp = $this->postJson('/users/'.$user->uuid.'/change-password', [
            'current_password' => 'OldPass123!',
            'password' => 'NewPass456!',
            'password_confirmation' => 'NewPass456!',
        ]);
        $resp->assertOk()->assertJsonPath('message', 'Password changed successfully');

        $this->assertTrue(Hash::check('NewPass456!', $user->fresh()->password));
    }

    public function test_change_password_fails_with_wrong_current_password(): void
    {
        $user = $this->makeActiveUser(['password' => bcrypt('Correct123!')]);
        $this->actingAs($user, 'sanctum');

        $resp = $this->postJson('/users/'.$user->uuid.'/change-password', [
            'current_password' => 'BadPass',
            'password' => 'NewPass456!',
            'password_confirmation' => 'NewPass456!',
        ]);
        $resp->assertStatus(422)
            ->assertJsonPath('errors.current_password.0', 'The current password is incorrect.');
    }

    public function test_user_cannot_change_another_users_password(): void
    {
        $user = $this->makeActiveUser(['password' => bcrypt('OldPass123!')]);
        $other = $this->makeActiveUser(['password' => bcrypt('OtherPass123!')]);
        $this->actingAs($user, 'sanctum');

        $resp = $this->postJson('/users/'.$other->uuid.'/change-password', [
            'current_password' => 'OtherPass123!',
            'password' => 'HackedNew123!',
            'password_confirmation' => 'HackedNew123!',
        ]);
        $resp->assertStatus(403);
        $this->assertTrue(Hash::check('OtherPass123!', $other->fresh()->password));
    }

    public function test_change_password_requires_confirmation(): void
    {
        $user = $this->makeActiveUser(['password' => bcrypt('OldPass123!')]);
        $this->actingAs($user, 'sanctum');

        $resp = $this->postJson('/users/'.$user->uuid.'/change-password', [
            'current_password' => 'OldPass123!',
            'password' => 'NewPass456!',
            'password_confirmation' => 'Mismatch!',
        ]);
        $resp->assertStatus(422)
            ->assertJsonPath('errors.password.0', 'The password field confirmation does not match.');
    }

    /* -------------------- update preferences -------------------- */
    public function test_user_can_update_preferences(): void
    {
        $user = $this->makeActiveUser([
            'notify_job_complete' => false,
            'preferred_theme' => 'light',
        ]);
        $this->actingAs($user, 'sanctum');

        $resp = $this->putJson('/users/'.$user->uuid.'/preferences', [
            'notify_job_complete' => true,
            'preferred_theme' => 'dark',
        ]);
        $resp->assertOk()
            ->assertJsonPath('data.notify_job_complete', true)
            ->assertJsonPath('data.preferred_theme', 'dark');
    }

    public function test_preferences_rejects_invalid_theme(): void
    {
        $user = $this->makeActiveUser();
        $this->actingAs($user, 'sanctum');

        $resp = $this->putJson('/users/'.$user->uuid.'/preferences', [
            'preferred_theme' => 'neon',
        ]);
        $resp->assertStatus(422)
            ->assertJsonPath('errors.preferred_theme.0', 'The selected preferred theme is invalid.');
    }

    public function test_nobody_can_change_someone_elses_preferences(): void
    {
        $other = $this->makeActiveUser(['preferred_theme' => 'light']);
        $this->actingAs($this->makeActiveUser(), 'sanctum');

        $this->putJson("/users/{$other->uuid}/preferences", ['preferred_theme' => 'dark'])->assertForbidden();
        $this->assertSame('light', $other->fresh()->preferred_theme);
    }
}

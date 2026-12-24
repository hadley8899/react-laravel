<?php

namespace Tests\Feature\Company;

use App\Models\Company;
use App\Models\User;
use App\Notifications\CustomResetPassword;
use App\Notifications\NewUserInvite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CompanyUserManagementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_company_users_excluding_self_and_super_admins(): void
    {
        $company = $this->makeCompany();
        $admin = $this->actingSuperAdmin($company);

        $normal = $this->makeUser($company, ['name' => 'Normal User']);
        $otherSuper = $this->makeUser($company, ['name' => 'Hidden Super']);
        $otherCompany = $this->makeUser($this->makeCompany(), ['name' => 'Other Co']);

        $this->ensureRole(User::ROLE_SUPER_ADMIN);
        $this->ensurePermission('manage_users');
        $otherSuper->assignRole(User::ROLE_SUPER_ADMIN);

        $resp = $this->getJson('/company/users');
        $resp->assertOk();
        $uuids = collect($resp->json('data'))->pluck('uuid');

        $this->assertTrue($uuids->contains($normal->uuid));
        $this->assertFalse($uuids->contains($admin->uuid));
        $this->assertFalse($uuids->contains($otherSuper->uuid));
        $this->assertFalse($uuids->contains($otherCompany->uuid));
    }

    private function makeCompany(array $overrides = []): Company
    {
        return Company::factory()->create(array_merge(['status' => 'Active'], $overrides));
    }

    private function actingSuperAdmin(Company $company): User
    {
        $this->ensurePermission('manage_users');
        $role = $this->ensureRole(User::ROLE_SUPER_ADMIN);
        if (! $role->hasPermissionTo('manage_users')) {
            $role->givePermissionTo('manage_users');
        }
        $user = $this->makeUser($company);
        $user->assignRole(User::ROLE_SUPER_ADMIN);
        if (! $user->hasPermissionTo('manage_users')) {
            $user->givePermissionTo('manage_users');
        }
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    private function ensurePermission(string $name): Permission
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    private function ensureRole(string $name): Role
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    /* -------------------- index -------------------- */

    private function makeUser(Company $company, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'company_id' => $company->id,
            'status' => 'active',
            'email_verified_at' => now(),
            'password' => bcrypt('Password123!'),
        ], $overrides));
    }

    public function test_index_requires_manage_users_permission(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company);
        $this->ensurePermission('manage_users'); // create permission, do not assign
        $this->actingAs($user, 'sanctum');
        $this->getJson('/company/users')->assertStatus(403);
    }

    /* -------------------- store -------------------- */
    public function test_store_creates_invited_user_and_sends_notification_and_role(): void
    {
        Notification::fake();
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);

        $this->ensureRole('manager');

        $payload = [
            'name' => 'Invited User',
            'email' => 'invited@example.com',
            'role' => 'manager',
        ];

        $resp = $this->postJson('/company/users', $payload);
        $resp->assertStatus(201)->assertJsonPath('data.name', 'Invited User');

        $this->assertDatabaseHas('users', [
            'email' => 'invited@example.com',
            'status' => 'invited',
        ]);

        $user = User::where('email', 'invited@example.com')->first();
        $this->assertNotNull($user->invitation_token);
        $this->assertTrue($user->hasRole('manager'));

        Notification::assertSentTo($user, NewUserInvite::class);
    }

    public function test_store_validation_rejects_duplicate_email(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $this->makeUser($company, ['email' => 'dup@example.com']);

        $resp = $this->postJson('/company/users', [
            'name' => 'Another',
            'email' => 'dup@example.com',
        ]);
        $resp->assertStatus(422)->assertJsonPath('errors.email.0', 'The email has already been taken.');
    }

    /* -------------------- show -------------------- */
    public function test_show_returns_user_in_same_company(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $target = $this->makeUser($company, ['name' => 'Target User']);

        $resp = $this->getJson('/company/users/'.$target->uuid);
        $resp->assertOk()->assertJsonPath('data.uuid', $target->uuid);
    }

    public function test_show_for_user_in_other_company_returns_403(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $otherUser = $this->makeUser($this->makeCompany());

        $resp = $this->getJson('/company/users/'.$otherUser->uuid);
        $resp->assertStatus(403);
    }

    /* -------------------- update -------------------- */
    public function test_update_updates_fields_and_role(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);

        $this->ensureRole('manager');
        $this->ensureRole('editor');

        $user = $this->makeUser($company, ['name' => 'Old Name', 'email' => 'old@example.com']);
        $user->assignRole('manager');

        $resp = $this->putJson('/company/users/'.$user->uuid, [
            'name' => 'New Name',
            'email' => 'new@example.com',
            'status' => 'active',
            'role' => 'editor',
        ]);
        $resp->assertOk()->assertJsonPath('data.name', 'New Name');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New Name',
            'email' => 'new@example.com',
        ]);
        $this->assertTrue($user->fresh()->hasRole('editor'));
    }

    public function test_update_validation_rejects_duplicate_email(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $this->makeUser($company, ['email' => 'first@example.com']);
        $user2 = $this->makeUser($company, ['email' => 'second@example.com']);

        $this->putJson('/company/users/'.$user2->uuid, ['email' => 'first@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');
    }

    /* -------------------- destroy -------------------- */
    public function test_destroy_deletes_user(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $victim = $this->makeUser($company);

        $resp = $this->deleteJson('/company/users/'.$victim->uuid);
        $resp->assertStatus(204);
        $this->assertDatabaseMissing('users', ['id' => $victim->id]);
    }

    public function test_destroy_cannot_delete_self(): void
    {
        $company = $this->makeCompany();
        $self = $this->actingSuperAdmin($company);

        $resp = $this->deleteJson('/company/users/'.$self->uuid);
        $resp->assertStatus(422)
            ->assertJsonPath('error', 'You cannot delete your own account');
        $this->assertDatabaseHas('users', ['id' => $self->id]);
    }

    /* -------------------- update status -------------------- */
    public function test_update_status_changes_status(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $user = $this->makeUser($company, ['status' => 'active']);

        $resp = $this->putJson('/company/users/'.$user->uuid.'/status', [
            'status' => 'inactive',
        ]);
        $resp->assertOk()->assertJsonPath('data.status', 'inactive');
        $this->assertEquals('inactive', $user->fresh()->status);
    }

    public function test_update_status_rejects_invalid_status(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $user = $this->makeUser($company);

        $resp = $this->putJson('/company/users/'.$user->uuid.'/status', [
            'status' => 'bogus',
        ]);
        $resp->assertStatus(422)
            ->assertJsonPath('errors.status.0', 'The selected status is invalid.');
    }

    public function test_update_status_cannot_deactivate_self(): void
    {
        $company = $this->makeCompany();
        $self = $this->actingSuperAdmin($company);
        $this->putJson('/company/users/'.$self->uuid.'/status', ['status' => 'inactive'])
            ->assertStatus(422)
            ->assertJsonPath('errors.status.0', 'You cannot deactivate your own account');
    }

    public function test_update_status_requires_permission(): void
    {
        $company = $this->makeCompany();
        $this->ensurePermission('manage_users'); // create but not assign
        $user = $this->makeUser($company); // no permission
        $other = $this->makeUser($company);
        $this->actingAs($user, 'sanctum');
        $this->putJson('/company/users/'.$other->uuid.'/status', ['status' => 'inactive'])
            ->assertStatus(403);
    }

    /* -------------------- assign roles -------------------- */
    public function test_assign_roles_syncs_roles(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $this->ensureRole('alpha');
        $this->ensureRole('beta');

        $user = $this->makeUser($company);
        $user->assignRole('alpha');

        $resp = $this->putJson('/company/users/'.$user->uuid.'/roles', [
            'roles' => ['beta'],
        ]);
        $resp->assertOk();
        $this->assertTrue($user->fresh()->hasRole('beta'));
        $this->assertFalse($user->fresh()->hasRole('alpha'));
    }

    public function test_assign_roles_validation_fails_for_unknown_role(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $user = $this->makeUser($company);

        $this->putJson('/company/users/'.$user->uuid.'/roles', [
            'roles' => ['does-not-exist'],
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['roles.0']]);
    }

    public function test_assign_roles_requires_permission(): void
    {
        $company = $this->makeCompany();
        $this->ensurePermission('manage_users'); // create only
        $user = $this->makeUser($company);
        $target = $this->makeUser($company);
        $this->ensureRole('alpha');
        $this->actingAs($user, 'sanctum');
        $this->putJson('/company/users/'.$target->uuid.'/roles', ['roles' => ['alpha']])
            ->assertStatus(403);
    }

    /* -------------------- assign permissions -------------------- */
    public function test_assign_permissions_syncs_permissions(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);

        $this->ensurePermission('do-a');
        $this->ensurePermission('do-b');

        $user = $this->makeUser($company);
        $user->givePermissionTo('do-a');

        $resp = $this->putJson('/company/users/'.$user->uuid.'/permissions', [
            'permissions' => ['do-b'],
        ]);
        $resp->assertOk();
        $fresh = $user->fresh();
        $this->assertTrue($fresh->hasPermissionTo('do-b'));
        $this->assertFalse($fresh->hasPermissionTo('do-a'));
    }

    public function test_assign_permissions_validation_fails_for_unknown_permission(): void
    {
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $user = $this->makeUser($company);

        $this->putJson('/company/users/'.$user->uuid.'/permissions', [
            'permissions' => ['missing-one'],
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['permissions.0']]);
    }

    public function test_assign_permissions_requires_permission(): void
    {
        $company = $this->makeCompany();
        $this->ensurePermission('manage_users'); // create only
        $user = $this->makeUser($company);
        $target = $this->makeUser($company);
        $this->ensurePermission('do-a');
        $this->actingAs($user, 'sanctum');
        $this->putJson('/company/users/'.$target->uuid.'/permissions', ['permissions' => ['do-a']])
            ->assertStatus(403);
    }

    /* -------------------- reset password -------------------- */
    public function test_an_admin_reset_emails_a_link_and_never_shows_a_password(): void
    {
        Notification::fake();
        $company = $this->makeCompany();
        $this->actingSuperAdmin($company);
        $user = $this->makeUser($company, ['password' => bcrypt('OldPass123!')]);

        $this->postJson("/company/users/{$user->uuid}/reset-password", ['password' => 'Chosen123!'])
            ->assertOk()->assertExactJson(['message' => 'We have emailed them a link to choose a new password.']);

        $this->assertFalse(Hash::check('OldPass123!', $user->fresh()->password));
        $this->assertFalse(Hash::check('Chosen123!', $user->fresh()->password));
        Notification::assertSentTo($user, CustomResetPassword::class);
    }
}

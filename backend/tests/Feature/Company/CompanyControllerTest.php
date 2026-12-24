<?php

namespace Tests\Feature\Company;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CompanyControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_company_returns_company(): void
    {
        $company = $this->makeCompany(['name' => 'Acme Inc']);
        $user = $this->makeUser($company);
        $this->auth($user);

        $this->getJson('/current-company')
            ->assertOk()
            ->assertJsonPath('data.name', 'Acme Inc');
    }

    private function makeCompany(array $overrides = []): Company
    {
        return Company::factory()->create(array_merge(['status' => 'Active'], $overrides));
    }

    private function makeUser(?Company $company = null, array $permissions = []): User
    {
        $company = $company ?: $this->makeCompany();
        $user = User::factory()->create([
            'company_id' => $company->id,
            'status' => 'active',
            'email_verified_at' => now(),
            'password' => bcrypt('Password123!'),
        ]);

        if (! empty($permissions)) {
            foreach ($permissions as $perm) {
                Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $user->givePermissionTo($permissions);
        }

        return $user->fresh();
    }

    /* -------------------- current company -------------------- */

    private function auth(User $user): void
    {
        $this->actingAs($user, 'sanctum');
    }

    public function test_current_company_404_when_user_has_no_company(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company);
        // Soft delete the company instead of nulling FK (company relation should resolve to null)
        $company->delete();
        $this->auth($user);

        $this->getJson('/current-company')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Company not found for the user.');
    }

    /* -------------------- index (authorization) -------------------- */
    public function test_only_account_switchers_can_list_every_account(): void
    {
        Permission::firstOrCreate(['name' => 'view_settings', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $companyA = $this->makeCompany(['name' => 'Company A']);
        $this->makeCompany(['name' => 'Company B']);

        $this->auth($this->makeUser($companyA));
        $this->getJson('/companies')->assertStatus(403);

        $this->auth($this->makeUser($companyA, ['view_settings']));
        $this->assertSame(['Company A'], collect($this->getJson('/companies')->assertOk()->json('data'))->pluck('name')->all());

        $this->auth($this->makeUser($companyA, ['switch_companies']));
        $names = collect($this->getJson('/companies')->assertOk()->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Company A'));
        $this->assertTrue($names->contains('Company B'));
    }

    /* -------------------- update settings -------------------- */
    public function test_update_settings_updates_allowed_fields(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company, ['update_appointment_settings']);
        $this->auth($user);

        $settings = [
            'default_appointment_duration' => 45,
            'enable_online_booking' => true,
            'send_appointment_reminders' => false,
            'appointment_buffer_time' => 10,
            'min_booking_notice_hours' => 24,
        ];
        $this->putJson('/companies/'.$company->uuid.'/settings', $settings)
            ->assertOk()->assertJsonPath('data.default_appointment_duration', 45);

        $this->assertDatabaseHas('companies', ['id' => $company->id] + $settings);
    }

    public function test_update_settings_forbidden_for_other_company(): void
    {
        $companyA = $this->makeCompany();
        $companyB = $this->makeCompany();
        $userA = $this->makeUser($companyA, ['update_appointment_settings']);
        $this->auth($userA);

        $this->putJson('/companies/'.$companyB->uuid.'/settings', [
            'timezone' => 'UTC',
        ])->assertStatus(403);
    }

    public function test_update_settings_requires_permission(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company); // missing update_company
        $this->auth($user);

        $this->putJson('/companies/'.$company->uuid.'/settings', [
            'timezone' => 'UTC',
        ])->assertStatus(403);
    }

    /* -------------------- update billing -------------------- */
    public function test_update_billing_updates_fields(): void
    {
        $company = $this->makeCompany(['invoice_prefix' => 'OLD']);
        $user = $this->makeUser($company, ['update_invoice_settings']);
        $this->auth($user);

        $payload = [
            'invoice_prefix' => 'INV',
            'default_payment_terms' => 'Net30',
            'invoice_footer_notes' => 'Thank you!',
        ];

        $this->putJson('/companies/'.$company->uuid.'/billing', $payload)
            ->assertOk()
            ->assertJsonPath('data.invoice_prefix', 'INV')
            ->assertJsonPath('data.default_payment_terms', 'Net30')
            ->assertJsonPath('data.invoice_footer_notes', 'Thank you!');

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'invoice_prefix' => 'INV',
            'default_payment_terms' => 'Net30',
            'invoice_footer_notes' => 'Thank you!',
        ]);
    }

    public function test_update_billing_validation_error_for_invalid_terms(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company, ['update_invoice_settings']);
        $this->auth($user);

        $this->putJson('/companies/'.$company->uuid.'/billing', [
            'default_payment_terms' => 'Net45', // invalid
        ])->assertStatus(422)
            ->assertJsonPath('errors.default_payment_terms.0', 'The selected default payment terms is invalid.');
    }

    public function test_update_billing_requires_permission(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser($company); // lacks permission
        $this->auth($user);

        $this->putJson('/companies/'.$company->uuid.'/billing', [
            'invoice_prefix' => 'INV',
        ])->assertStatus(403);
    }

    /* -------------------- update (plan field restriction) -------------------- */
    public function test_a_new_logo_replaces_the_old_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('company-logos/existing.png', 'logo');
        $company = $this->makeCompany(['logo_path' => 'company-logos/existing.png']);
        $this->auth($this->makeUser($company, ['update_company']));

        $this->post('/companies/'.$company->uuid.'?_method=PUT', ['logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])->assertOk();

        Storage::disk('public')->assertMissing('company-logos/existing.png');
        Storage::disk('public')->assertExists($company->fresh()->logo_path);
    }

    public function test_update_company_plan_fields_are_restricted_without_permission(): void
    {
        $company = $this->makeCompany(['plan' => 'Free', 'status' => 'Active']);
        $user = $this->makeUser($company, ['update_company']); // no plan settings permission
        $this->auth($user);

        $payload = [
            'name' => 'New Name',
            'plan' => 'Pro',
            'status' => 'Inactive',
        ];

        $this->putJson('/companies/'.$company->uuid, $payload)
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.plan', 'Free') // unchanged
            ->assertJsonPath('data.status', 'Active'); // unchanged;

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'name' => 'New Name',
            'plan' => 'Free',
            'status' => 'Active',
        ]);
    }

    public function test_update_company_plan_fields_with_permission(): void
    {
        $company = $this->makeCompany(['plan' => 'Free', 'status' => 'Active']);
        $user = $this->makeUser($company, ['update_company', 'update_company_plan_settings']);
        $this->auth($user);

        $payload = [
            'plan' => 'Pro',
            'status' => 'Inactive',
        ];

        $this->putJson('/companies/'.$company->uuid, $payload)
            ->assertOk()
            ->assertJsonPath('data.plan', 'Pro')
            ->assertJsonPath('data.status', 'Inactive');

        $this->assertDatabaseHas('companies', [
            'id' => $company->id,
            'plan' => 'Pro',
            'status' => 'Inactive',
        ]);
    }

    /* -------------------- switch company -------------------- */
    public function test_switch_company_requires_permission(): void
    {
        $company1 = $this->makeCompany(['name' => 'Company 1']);
        $company2 = $this->makeCompany(['name' => 'Company 2']);
        $user = $this->makeUser($company1); // no permission
        $this->auth($user);

        $this->postJson('/companies/switch-company', ['company_id' => $company2->uuid])
            ->assertStatus(403);

        $userWithPerm = $this->makeUser($company1, ['switch_companies']);
        $this->auth($userWithPerm);
        $this->postJson('/companies/switch-company', ['company_id' => $company2->uuid])
            ->assertOk()
            ->assertJsonPath('data.company.uuid', $company2->uuid);

        $this->assertDatabaseHas('users', [
            'id' => $userWithPerm->id,
            'company_id' => $company2->id,
        ]);
    }

    public function test_switch_company_404_when_target_not_found(): void
    {
        $company1 = $this->makeCompany();
        $user = $this->makeUser($company1, ['switch_companies']);
        $this->auth($user);

        $this->postJson('/companies/switch-company', ['company_id' => 'non-existent-uuid'])
            ->assertStatus(404);
    }
}

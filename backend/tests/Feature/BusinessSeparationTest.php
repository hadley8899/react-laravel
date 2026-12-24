<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One business must never see or change another's records, and a role only opens what it lists. */
class BusinessSeparationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->company = Company::factory()->create();
        $this->theirs = Customer::factory()->create(['first_name' => 'Secret']);
        $this->actingAs($this->member('Admin'), 'sanctum');
    }

    public function test_the_dashboard_only_counts_our_own_business(): void
    {
        Customer::factory()->for($this->company)->create(['status' => 'Active']);

        $overview = $this->getJson('/dashboard/overview')->assertOk();
        $this->assertSame(1, $overview->json('data.customers'));
        $this->assertSame(1, $overview->json('data.total_users'));
        $this->assertEquals(['Active' => 1], $this->getJson('/dashboard/charts')->assertOk()->json('data.customers_by_status'));
        $this->getJson('/dashboard/activity')->assertOk()->assertDontSee('Secret');
    }

    public function test_another_businesss_records_cannot_be_opened(): void
    {
        $response = $this->getJson("/customers/{$this->theirs->uuid}");
        $this->assertContains($response->status(), [403, 404]);
        $response->assertDontSee('Secret');
    }

    public function test_two_businesses_can_have_the_same_customer(): void
    {
        $details = ['first_name' => 'Sam', 'last_name' => 'Taylor', 'email' => $this->theirs->email, 'phone' => '01632 960144', 'status' => 'Active'];

        $this->postJson('/customers', $details)->assertSuccessful();
        $this->postJson('/customers', $details)->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_a_basic_user_can_look_but_not_change_or_send(): void
    {
        $customer = Customer::factory()->for($this->company)->create();
        $this->actingAs($this->member('User'), 'sanctum');

        $this->getJson('/customers')->assertOk();
        foreach ([
            ['DELETE', "/customers/{$customer->uuid}"],
            ['POST', '/tokens'], ['GET', '/company/users'],
        ] as [$method, $path]) {
            $this->json($method, $path)->assertForbidden();
        }
    }

    private function member(string $role): User
    {
        return User::factory()->for($this->company)->create()->assignRole($role);
    }
}

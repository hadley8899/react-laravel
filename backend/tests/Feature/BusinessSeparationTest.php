<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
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
        $ours = Customer::factory()->for($this->company)->create();
        Invoice::factory()->create(['customer_id' => $ours->id, 'status' => 'Paid', 'total' => 120]);
        Invoice::factory()->create(['customer_id' => $this->theirs->id, 'status' => 'Paid', 'total' => 999]);

        $overview = $this->getJson('/dashboard/overview')->assertOk();
        $this->assertEquals(120, $overview->json('data.revenue'));
        $this->assertSame(1, $overview->json('data.total_users'));
        $this->assertEquals(['Paid' => 120], $this->getJson('/dashboard/charts')->assertOk()->json('data.revenue_by_source'));
        $this->getJson('/dashboard/activity')->assertOk()->assertDontSee('Secret');
    }

    public function test_another_businesss_records_cannot_be_opened(): void
    {
        $company = $this->theirs->company;
        $tag = Tag::factory()->for($company)->create();
        $tag->customers()->attach($this->theirs);
        $vehicle = Vehicle::factory()->create(['customer_id' => $this->theirs->id]);
        $invoice = Invoice::factory()->create(['customer_id' => $this->theirs->id]);
        $template = EmailTemplate::factory()->for($company)->create();
        $import = CustomerImport::query()->create(['company_id' => $company->id, 'user_id' => User::factory()->for($company)->create()->id, 'filename' => 'a.csv', 'disk_path' => 'a.csv']);

        foreach ([
            "/customers/{$this->theirs->uuid}", "/tags/{$tag->uuid}", "/tags/{$tag->uuid}/customers", "/vehicles/{$vehicle->uuid}",
            "/invoices/{$invoice->uuid}", "/invoices/{$invoice->uuid}/pdf", "/customer-imports/{$import->uuid}", "/customer-imports/{$import->uuid}/failures",
        ] as $path) {
            $response = $this->getJson($path);
            $this->assertContains($response->status(), [403, 404], $path);
            $response->assertDontSee('Secret');
        }
        $this->assertContains($this->postJson("/templates/{$template->uuid}/duplicate")->status(), [403, 404]);
        $this->assertSame(1, EmailTemplate::query()->count());
    }

    public function test_a_vehicle_cannot_be_given_to_another_businesss_customer(): void
    {
        $this->postJson('/vehicles', ['customer_id' => $this->theirs->uuid, 'make' => 'Ford', 'model' => 'Fiesta', 'registration' => 'AB12 CDE'])->assertUnprocessable();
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
        $tag = Tag::factory()->for($this->company)->create();
        $this->actingAs($this->member('User'), 'sanctum');

        $this->getJson('/customers')->assertOk();
        foreach ([
            ['POST', '/campaigns'], ['POST', '/company-variables'], ['POST', '/contact-custom-variables'], ['POST', '/sending-domains'],
            ['POST', '/invoices'], ['POST', '/customer-imports'], ['DELETE', "/tags/{$tag->uuid}"], ['DELETE', "/customers/{$customer->uuid}"],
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

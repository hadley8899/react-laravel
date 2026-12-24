<?php

namespace Tests\Feature;

use App\Enums\CampaignContactStatus;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\FromAddress;
use App\Models\SendingDomain;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Tag $tag;

    private EmailTemplate $template;

    private FromAddress $from;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->company = Company::factory()->create(['name' => 'Paper & Pine']);
        $this->actingAs(User::factory()->for($this->company)->create()->assignRole('Admin'), 'sanctum');
        $this->tag = Tag::factory()->for($this->company)->create();
        $this->template = EmailTemplate::factory()->for($this->company)->create([
            'type' => 'html', 'html_source' => '<p>Hello {{ CUSTOMER.FIRST_NAME }}</p>', 'html_cached' => '<p>Hello {{ CUSTOMER.FIRST_NAME }}</p>', 'text_cached' => 'Hello',
        ]);
        $domain = SendingDomain::query()->create(['company_id' => $this->company->id, 'domain' => 'mail.example.com', 'state' => 'active']);
        $this->from = FromAddress::query()->create(['company_id' => $this->company->id, 'sending_domain_id' => $domain->id, 'local_part' => 'hello', 'name' => 'Hello', 'verified' => true]);
    }

    public function test_a_campaign_goes_to_active_customers_with_the_tag(): void
    {
        $sam = $this->customer(['first_name' => '<b>Sam</b>']);
        $this->customer(['status' => 'Inactive']);
        Customer::factory()->for($this->company)->create();

        $this->postJson('/customers/count-by-tags', ['tags' => [$this->tag->uuid]])->assertOk()->assertJsonPath('count', 1);
        $this->create()->assertCreated();

        $campaign = Campaign::query()->sole();
        $this->assertSame([$sam->id], $campaign->contacts()->pluck('customer_id')->all());
        $this->assertSame(CampaignContactStatus::Sent, $campaign->contacts()->sole()->status);
        $sent = Mail::getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertStringContainsString('Hello &lt;b&gt;Sam&lt;/b&gt;', $sent->getHtmlBody());
    }

    public function test_another_businesss_template_or_tags_cannot_be_used(): void
    {
        $this->customer();

        $this->create(['template_uuid' => EmailTemplate::factory()->create()->uuid])->assertNotFound();
        $this->create(['tag_uuids' => [Tag::factory()->create()->uuid]])->assertUnprocessable()->assertJsonValidationErrors('tag_uuids');
        $this->assertSame(0, Campaign::query()->count());
    }

    public function test_a_copy_of_a_template_keeps_its_contents(): void
    {
        $uuid = $this->postJson("/templates/{$this->template->uuid}/duplicate")->assertCreated()->json('data.uuid');

        $copy = EmailTemplate::query()->where('uuid', $uuid)->sole();
        $this->assertNotSame($this->template->id, $copy->id);
        $this->assertSame($this->template->html_source, $copy->html_source);
        $this->assertSame('html', $copy->type);
    }

    public function test_only_mailgun_can_report_what_happened_to_an_email(): void
    {
        config(['services.mailgun.signing_secret' => 'signing-key']);
        $this->customer();
        $this->create()->assertCreated();
        $contact = Campaign::query()->sole()->contacts()->sole();
        $contact->update(['provider_message_id' => '<abc@mail.example.com>']);

        $this->report('opened', ['signature' => 'forged'])->assertStatus(400);
        $this->postJson('/webhooks/mailgun', [])->assertStatus(400);
        config(['services.mailgun.signing_secret' => null, 'services.mailgun.secret' => null]);
        $this->report('opened', ['signature' => hash_hmac('sha256', '1token', '')])->assertStatus(400);
        config(['services.mailgun.signing_secret' => 'signing-key']);
        $this->assertSame(CampaignContactStatus::Sent, $contact->fresh()->status);

        $this->report('opened')->assertOk();
        $this->assertSame(CampaignContactStatus::Opened, $contact->fresh()->status);
        $this->report('clicked')->assertOk();
        $this->report('opened')->assertOk();
        $this->report('failed', [], ['severity' => 'temporary'])->assertOk();
        $this->assertSame(CampaignContactStatus::Clicked, $contact->fresh()->status);
        $this->report('failed', [], ['severity' => 'permanent'])->assertOk();
        $this->assertSame(CampaignContactStatus::Bounced, $contact->fresh()->status);
    }

    private function customer(array $details = []): Customer
    {
        $customer = Customer::factory()->for($this->company)->create($details);
        $customer->tags()->attach($this->tag);

        return $customer;
    }

    private function create(array $changes = []): TestResponse
    {
        return $this->postJson('/campaigns', $changes + [
            'template_uuid' => $this->template->uuid, 'subject' => 'Hello', 'preheader_text' => 'Hi', 'from_address_uuid' => $this->from->uuid, 'tag_uuids' => [$this->tag->uuid],
        ]);
    }

    private function report(string $event, array $signature = [], array $details = []): TestResponse
    {
        return $this->postJson('/webhooks/mailgun', [
            'signature' => $signature + ['timestamp' => '1', 'token' => 'token', 'signature' => hash_hmac('sha256', '1token', 'signing-key')],
            'event-data' => $details + ['event' => $event, 'message' => ['headers' => ['message-id' => 'abc@mail.example.com']]],
        ]);
    }
}

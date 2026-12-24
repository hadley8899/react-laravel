<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\MediaAsset;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        Storage::fake('local');
        $this->seed(PermissionSeeder::class);
        $this->company = Company::factory()->create();
        $this->actingAs(User::factory()->for($this->company)->create()->assignRole('Admin'), 'sanctum');
    }

    public function test_a_picture_is_stored_with_its_size(): void
    {
        $this->postJson('/media/assets', ['file' => UploadedFile::fake()->image('cat.png', 40, 30)])->assertCreated();

        $asset = MediaAsset::query()->sole();
        $this->assertSame([40, 30], [$asset->width, $asset->height]);
        Storage::disk('media')->assertExists($asset->filename);
    }

    public function test_a_file_a_browser_would_run_is_refused_whatever_it_is_called(): void
    {
        foreach (['page.html' => '<html><script>alert(1)</script></html>', 'shell.php' => '<?php echo 1;', 'drawing.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>', 'cat.png' => '<?php echo 1;'] as $name => $contents) {
            // A fake upload reports the type its name suggests, so these are real files.
            file_put_contents($path = tempnam(sys_get_temp_dir(), 'upload'), $contents);
            $this->postJson('/media/assets', ['file' => new UploadedFile($path, $name, test: true)])->assertUnprocessable();
        }
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_a_folder_cannot_go_inside_itself(): void
    {
        $outer = $this->postJson('/media/directories', ['name' => 'Outer'])->assertCreated()->json('data.uuid');
        $inner = $this->postJson('/media/directories', ['name' => 'Inner', 'parent_uuid' => $outer])->assertCreated()->json('data.uuid');

        $this->patchJson("/media/directories/{$outer}", ['parent_uuid' => $inner])->assertUnprocessable();
    }

    public function test_media_needs_permission(): void
    {
        $this->actingAs(User::factory()->for($this->company)->create(), 'sanctum');

        $this->getJson('/media/assets')->assertForbidden();
        $this->postJson('/media/assets', ['file' => UploadedFile::fake()->image('cat.png')])->assertForbidden();
    }

    public function test_an_import_fills_in_customers_and_stays_in_its_own_business(): void
    {
        $tag = Tag::factory()->for($this->company)->create();
        $theirTag = Tag::factory()->create();
        $file = UploadedFile::fake()->createWithContent('people.csv', "first,last,email,groups\nSam,Taylor,sam@example.com,\"Trade,{$theirTag->id}\"\n,,broken@example.com,\n");
        $uuid = $this->postJson('/customer-imports', ['file' => $file])->assertCreated()->json('uuid');
        $mapping = ['first' => 'first_name', 'last' => 'last_name', 'email' => 'email', 'groups' => 'tags'];

        $this->patchJson("/customer-imports/{$uuid}", ['mapping' => ['first' => 'company_id'] + $mapping])->assertUnprocessable();
        $this->patchJson("/customer-imports/{$uuid}", ['mapping' => $mapping, 'bulk_tag_ids' => [$tag->uuid, $theirTag->uuid]])->assertOk();

        $import = CustomerImport::query()->sole();
        $this->assertSame(['finished', 1, 1], [$import->status, $import->imported_rows, $import->failed_rows]);
        $customer = Customer::query()->sole();
        $this->assertSame($this->company->id, $customer->company_id);
        $this->assertEqualsCanonicalizing([$tag->name, 'Trade', (string) $theirTag->id], $customer->tags()->pluck('name')->all());
        $this->assertSame(0, $theirTag->customers()->count());
        $this->assertStringContainsString('could not be saved', $this->get("/customer-imports/{$uuid}/failures")->assertOk()->streamedContent());
    }
}

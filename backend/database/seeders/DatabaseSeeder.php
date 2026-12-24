<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;

/**
 * Enough made-up data to try every screen, in a few seconds. For a new, empty database only.
 */
class DatabaseSeeder extends Seeder
{
    /** Sign in as any of these with the password "password". */
    private const array USERS = [
        'test@example.com' => ['Test Super Admin', 'Super Admin'],
        'test-admin@example.com' => ['Test Admin', 'Admin'],
        'test-manager@example.com' => ['Test Manager', 'Manager'],
        'test-user@example.com' => ['Test User', 'User'],
    ];

    private const array TAGS = ['VIP', 'New customer', 'Follow up', 'Newsletter', 'Trade'];

    private const array ITEMS = [['Full service', 149.00], ['MOT', 54.85], ['Brake pads', 89.50], ['Labour', 65.00]];

    public function run(): void
    {
        $this->call([PermissionSeeder::class, EmailSectionTemplateSeeder::class, VehicleMakeModelSeeder::class]);

        $main = $this->company('Demo Company', 60);
        foreach (self::USERS as $email => [$name, $role]) {
            User::factory()->for($main)->create(['name' => $name, 'email' => $email])->assignRole($role);
        }
        EmailTemplate::factory()->count(6)->create(['company_id' => $main->id, 'created_by' => $main->users()->value('id')]);

        // A second business, to check that nothing leaks between them.
        $other = $this->company('Another Company', 10);
        User::factory()->for($other)->create(['name' => 'Other Admin', 'email' => 'other-admin@example.com'])->assignRole('Admin');
    }

    private function company(string $name, int $customers): Company
    {
        $company = Company::factory()->create(['name' => $name, 'slug' => null, 'setup_complete' => true]);
        (new CompanyVariableSeeder($company->id))->run();
        $tags = collect(self::TAGS)->map(fn (string $tag) => Tag::query()->create(['company_id' => $company->id, 'name' => $tag, 'color' => fake()->hexColor()]));

        Customer::factory()->count($customers)->for($company)->create()->each(function (Customer $customer, int $index) use ($company, $tags): void {
            $customer->tags()->sync($tags->random(random_int(0, 2))->pluck('id'));
            $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'company_id' => $company->id]);
            if ($index % 2 === 0) {
                Appointment::factory()->create(['vehicle_id' => $vehicle->id]);
            }
            if ($index % 3 === 0) {
                $this->invoice($customer);
            }
        });

        return $company;
    }

    private function invoice(Customer $customer): void
    {
        $items = collect(self::ITEMS)->random(random_int(1, 3));
        $subtotal = $items->sum(fn (array $item) => $item[1]);
        $tax = round($subtotal * 0.2, 2);
        Invoice::factory()
            ->create([
                'customer_id' => $customer->id, 'company_id' => $customer->company_id,
                'subtotal' => $subtotal, 'tax_rate' => 20, 'tax_amount' => $tax, 'total' => $subtotal + $tax,
            ])
            ->items()->createMany($items->map(fn (array $item) => [
                'description' => $item[0], 'quantity' => 1, 'unit_price' => $item[1], 'amount' => $item[1],
            ]));
    }
}

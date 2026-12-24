<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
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

    public function run(): void
    {
        $this->call([PermissionSeeder::class]);

        $main = $this->company('Demo Company', 60);
        foreach (self::USERS as $email => [$name, $role]) {
            User::factory()->for($main)->create(['name' => $name, 'email' => $email])->assignRole($role);
        }

        // A second business, to check that nothing leaks between them.
        $other = $this->company('Another Company', 10);
        User::factory()->for($other)->create(['name' => 'Other Admin', 'email' => 'other-admin@example.com'])->assignRole('Admin');
    }

    private function company(string $name, int $customers): Company
    {
        $company = Company::factory()->create(['name' => $name, 'slug' => null, 'setup_complete' => true]);
        Customer::factory()->count($customers)->for($company)->create();

        return $company;
    }
}

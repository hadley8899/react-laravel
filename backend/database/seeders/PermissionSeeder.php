<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * Seed the permissions and roles. Safe to run again after adding one: roles go back to what is listed here.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Create permissions
        $permissions = [
            // User management
            'manage_users',
            'view_users',

            // Settings
            'update_company',
            'view_settings',

            // Customers
            'view_customers',
            'update_customers',
            'create_customers',
            'delete_customers',

            // Reports
            'view_reports',

            // Keys for the public API
            'create_api_tokens',

            // Super Admin only
            'update_company_plan_settings', // can update plan, status, trial dates
            'switch_companies',
            'view_admin',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        // Create the super admin role and assign all permissions
        $role = Role::findOrCreate('Super Admin');
        $role->syncPermissions(Permission::all());

        // Create roles and assign permissions
        $role = Role::findOrCreate('Admin');
        $role->syncPermissions(array_diff($permissions, [
            'update_company_plan_settings', // Exclude plan settings for Admin
            'switch_companies', // Exclude switching companies for Admin
            'view_admin',
        ]));

        $role = Role::findOrCreate('Manager');
        $role->syncPermissions([
            'view_users',
            'view_settings',
            'view_reports',

            // Customers
            'view_customers',
            'create_customers',
            'update_customers',

        ]);

        $role = Role::findOrCreate('User');
        $role->syncPermissions([
            'view_settings',
            'view_reports',

            // Customers
            'view_customers',

        ]);
    }
}

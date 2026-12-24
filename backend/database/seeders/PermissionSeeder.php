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
            'update_appointment_settings',
            'update_invoice_settings',
            'view_settings',

            // Appointments
            'view_appointments',
            'update_appointments',
            'create_appointments',
            'delete_appointments',

            // Customers
            'view_customers',
            'update_customers',
            'create_customers',
            'delete_customers',

            // Invoices
            'view_invoices',
            'update_invoices',
            'create_invoices',
            'delete_invoices',

            // Vehicles
            'view_vehicles',
            'update_vehicles',
            'create_vehicles',
            'delete_vehicles',

            // Media Library
            'view_media',
            'create_media',
            'update_media',
            'delete_media',
            'manage_media',   // shorthand “all-access” if you want to gate the whole feature

            // Email
            'view_email_templates',
            'create_email_templates',
            'update_email_templates',
            'delete_email_templates',
            'view_campaigns',
            'send_campaigns',
            'delete_campaigns',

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
            'update_appointment_settings',
            'update_invoice_settings',
            'view_reports',

            // Appointments
            'view_appointments',
            'create_appointments',
            'update_appointments',
            'delete_appointments',

            // Customers
            'view_customers',
            'create_customers',
            'update_customers',

            // Invoices
            'view_invoices',
            'create_invoices',
            'update_invoices',

            // Vehicles
            'view_vehicles',
            'create_vehicles',
            'update_vehicles',

            // Media Library
            'view_media',
            'create_media',
            'update_media',
            'delete_media',

            // Email
            'view_email_templates',
            'create_email_templates',
            'update_email_templates',
            'view_campaigns',
            'send_campaigns',
        ]);

        $role = Role::findOrCreate('User');
        $role->syncPermissions([
            'view_settings',
            'view_reports',

            // Appointments
            'view_appointments',
            'create_appointments',
            'update_appointments',

            // Customers
            'view_customers',

            // Invoices
            'view_invoices',

            // Vehicles
            'view_vehicles',

            // Media Library
            'view_media',
            'create_media',
            'update_media',
            'delete_media',
        ]);
    }
}

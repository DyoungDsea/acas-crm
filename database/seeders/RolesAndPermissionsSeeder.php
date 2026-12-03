<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// Safe to run again at any time (`php artisan db:seed --class=RolesAndPermissionsSeeder`):
// it creates what is missing and re-syncs each role's permissions to the
// lists below, so changing a list here and re-running IS how you change
// what a role can do. Users keep their roles.
//
// Super admins bypass all checks (Gate::before in AppServiceProvider).
// "System Administrator" in the ACAS wording is the existing
// `company_admin` role.
//
// Roles marked (own only) also see only their own records: quotations
// and orders they created or are assigned, customers assigned to them
// (see App\Support\Access).
class RolesAndPermissionsSeeder extends Seeder
{
    public const LABELS = [
        'company_admin' => 'System Administrator',
        'management' => 'Management',
        'sales_manager' => 'Sales Manager',
        'sales_representative' => 'Sales Representative',
        'inventory_officer' => 'Inventory / Store Officer',
        'finance_officer' => 'Finance Officer',
        'technical_officer' => 'Technical / After-Sales Officer',
        'supervisor' => 'Supervisor',
        'field_officer' => 'Field Officer',
        'staff' => 'Staff (general)',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [
            'contacts.view', 'contacts.manage',
            'deals.view', 'deals.manage',
            'orders.view', 'orders.manage',
            'payments.view', 'payments.record', 'receipts.void',
            'products.manage',
            'users.manage', 'settings.manage',
            'reports.view',
            'quotations.view', 'quotations.manage', 'quotations.approve',
            'expenses.view', 'expenses.manage', 'expenses.void',
            'stock.view', 'stock.manage',
            'deliveries.manage',
            'service.view', 'service.manage',
            'instalments.view', 'instalments.manage',
            'audit.view',
            'documents.view', 'documents.upload', 'documents.delete',
            'homes.view', 'homes.manage', 'homes.extend', 'jv.manage',
            'commissions.view', 'commissions.manage',
            'contracts.view', 'contracts.manage', 'outreach.view', 'outreach.manage',
            'procurement.view', 'procurement.manage',
            'fleet.view', 'fleet.manage', 'logistics.view', 'logistics.manage',
            'farms.view', 'farms.manage',
            'returns.manage',
        ];

        foreach ($all as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $roles = [
            // everything
            'company_admin' => $all,

            // everything except managing users and company settings
            'management' => array_values(array_diff($all, ['users.manage', 'settings.manage'])),

            'sales_manager' => [
                'returns.manage',
                'farms.view', 'farms.manage',
                'fleet.view', 'fleet.manage', 'logistics.view', 'logistics.manage',
                'procurement.view', 'procurement.manage',
                'contracts.view', 'contracts.manage', 'outreach.view', 'outreach.manage',
                'homes.view', 'homes.manage', 'commissions.view',
                'documents.view', 'documents.upload',
                'contacts.view', 'contacts.manage', 'deals.view', 'deals.manage',
                'orders.view', 'orders.manage', 'quotations.view', 'quotations.manage',
                'stock.view', 'deliveries.manage', 'reports.view', 'instalments.view', 'instalments.manage',
            ],

            // (own only)
            'sales_representative' => [
                'farms.view',
                'fleet.view', 'logistics.view',
                'procurement.view',
                'contracts.view', 'outreach.view',
                'homes.view', 'homes.manage',
                'documents.view', 'documents.upload',
                'contacts.view', 'contacts.manage', 'deals.view', 'deals.manage',
                'orders.view', 'orders.manage', 'quotations.view', 'quotations.manage', 'stock.view', 'instalments.view',
            ],

            'inventory_officer' => [
                'farms.view',
                'fleet.view', 'fleet.manage', 'logistics.view', 'logistics.manage',
                'procurement.view', 'procurement.manage',
                'contacts.view', 'orders.view', 'products.manage', 'stock.view', 'stock.manage', 'deliveries.manage',
            ],

            'finance_officer' => [
                'returns.manage',
                'farms.view',
                'fleet.view', 'logistics.view',
                'procurement.view', 'procurement.manage',
                'contracts.view', 'contracts.manage', 'outreach.view',
                'homes.view', 'commissions.view', 'commissions.manage',
                'documents.view', 'documents.upload',
                'contacts.view', 'orders.view', 'payments.view', 'payments.record', 'receipts.void',
                'quotations.view', 'expenses.view', 'expenses.manage', 'expenses.void', 'reports.view',
                'instalments.view', 'instalments.manage',
            ],

            'technical_officer' => [
                'farms.view', 'farms.manage',
                'fleet.view', 'fleet.manage', 'logistics.view', 'logistics.manage',
                'contracts.view', 'outreach.view', 'outreach.manage',
                'documents.view', 'documents.upload',
                'contacts.view', 'orders.view', 'stock.view', 'deliveries.manage', 'service.view', 'service.manage',
            ],

            'supervisor' => [
                'returns.manage',
                'farms.view', 'farms.manage',
                'fleet.view', 'fleet.manage', 'logistics.view', 'logistics.manage',
                'procurement.view',
                'contracts.view', 'contracts.manage', 'outreach.view', 'outreach.manage',
                'homes.view', 'homes.manage',
                'documents.view', 'documents.upload',
                'contacts.view', 'contacts.manage', 'orders.view', 'orders.manage',
                'quotations.view', 'quotations.manage', 'stock.view', 'deliveries.manage',
                'service.view', 'service.manage', 'reports.view',
            ],

            // (own only)
            'field_officer' => ['contacts.view', 'outreach.view', 'outreach.manage', 'documents.view', 'documents.upload', 'service.view', 'service.manage', 'farms.view', 'farms.manage'],

            // the original general role, plus quotations and viewing stock
            'staff' => [
                'contracts.view', 'outreach.view',
                'homes.view',
                'documents.view', 'documents.upload',
                'contacts.view', 'contacts.manage', 'deals.view', 'deals.manage',
                'orders.view', 'orders.manage', 'payments.view', 'payments.record',
                'quotations.view', 'quotations.manage', 'stock.view', 'deliveries.manage',
            ],
        ];

        foreach ($roles as $name => $permissions) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'])->syncPermissions($permissions);
        }
    }
}

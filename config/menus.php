<?php

// Sidebar menu trees. One file so both roles' navigation is visible
// at a glance and easy to reorder — the recursive sidebar-menu
// component renders whatever depth of "children" it finds, so a
// third or fourth level just works without touching the component.
//
// 'route' => null means "not built yet" — the component links these
// to '#' and fires a "coming soon" notice on click (see app.js)
// rather than a dead link with no feedback.
//
// 'types' => [...] restricts an item to specific company `type`
// values (see the Company model's themeKey()/type column) — used on
// the "Operations" branch below so a pharmacy doesn't see "Vehicles
// & bookings" and a farm doesn't see "Pharmacy stock". Items with no
// 'types' key are shown to every company.
//
// 'adminOnly' => true hides an item from plain staff — used on
// "Team" below, since staff/settings management is a company_admin
// concern. This is a UX convenience so staff never see a link that
// would 403 — the actual enforcement is the 'company_admin'
// middleware on those routes (see routes/web.php), not this file.
//
// 'can' => 'permission.name' hides an item from anyone who lacks that
// permission (see the S3 seeder). Like adminOnly it is cosmetic; the real
// enforcement is the can: middleware on each route in routes/web.php.
//
// Filtering for all of them happens in layouts/app.blade.php via
// acasFilterMenuForCompany() — this file stays pure data.
//
// IMPORTANT: only put routes here that every viewer of this menu is
// actually allowed to visit. The 'company' menu is shared by staff,
// company admins, AND a super admin who's browsing into a company —
// a route restricted to super admins (like super-admin.dashboard)
// does not belong in it, since a regular staff member clicking it
// would hit a 403. See layouts/app.blade.php for how a super-admin-
// only "back to overview" link gets added conditionally instead.

return [

    'super_admin' => [
        ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'route' => 'super-admin.dashboard'],
        ['label' => 'Companies', 'icon' => 'bi-buildings', 'route' => 'super-admin.companies.index'],
        [
            'label' => 'Team',
            'icon' => 'bi-people',
            'route' => null,
            'children' => [
                ['label' => 'Super admins', 'route' => 'super-admin.super-admins.index'],
                ['label' => 'Company admins', 'route' => 'super-admin.company-admins.index'],
            ],
        ],
        ['label' => 'Reports', 'icon' => 'bi-graph-up', 'route' => 'super-admin.reports.index'],
    ],

    'company' => [
        ['label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'route' => 'company.dashboard'],
        ['label' => 'Contacts', 'icon' => 'bi-people', 'route' => 'company.contacts.index', 'can' => 'contacts.view'],
        [
            'label' => 'Sales',
            'icon' => 'bi-cash-stack',
            'route' => null,
            'children' => [
                ['label' => 'Pipelines', 'route' => 'company.pipelines.index', 'types' => \App\Models\Company::PIPELINE_ENABLED_TYPES, 'can' => 'deals.view'],
                ['label' => 'Deals', 'route' => 'company.deals.index', 'types' => \App\Models\Company::PIPELINE_ENABLED_TYPES, 'can' => 'deals.view'],
                [
                    'label' => 'Orders',
                    'route' => null,
                    'children' => [
                        ['label' => 'All orders', 'route' => 'company.orders.index', 'excludeTypes' => ['automotive', 'hotel'], 'can' => 'orders.view'],
                        ['label' => 'Payments',   'route' => 'company.payments.index', 'excludeTypes' => ['automotive', 'hotel'], 'can' => 'payments.view'],
                        ['label' => 'Receipts',   'route' => 'company.receipts.index', 'excludeTypes' => ['automotive', 'hotel'], 'can' => 'payments.view'],
                        ['label' => 'Deliveries', 'route' => 'company.deliveries.index', 'excludeTypes' => ['automotive', 'hotel'], 'can' => 'deliveries.manage'],
                    ],
                ],
            ],
        ],
        [
            'label' => 'Products',
            'icon' => 'bi-box-seam',
            'route' => null,
            'excludeTypes' => ['automotive', 'hotel'],
            'children' => [
                ['label' => 'All products', 'route' => 'company.products.index'],
                ['label' => 'Categories', 'route' => 'company.product-categories.index'],
            ],
        ],
        ['label' => 'Reminders', 'icon' => 'bi-bell', 'route' => 'company.reminders.index', 'can' => 'orders.view'],
        ['label' => 'Returns & credit notes', 'icon' => 'bi-arrow-return-left', 'route' => 'company.returns.index', 'excludeTypes' => ['automotive', 'hotel'], 'can' => 'orders.view'],
        ['label' => 'Expenses', 'icon' => 'bi-wallet2', 'route' => 'company.expenses.index', 'can' => 'expenses.view'],
        ['label' => 'Quotations', 'icon' => 'bi-file-earmark-text', 'route' => 'company.quotations.index', 'can' => 'quotations.view'],
        ['label' => 'Leads & follow-ups', 'icon' => 'bi-telephone-inbound', 'route' => 'company.leads.index', 'can' => 'deals.view'],
        ['label' => 'Instalments', 'icon' => 'bi-calendar2-check', 'route' => 'company.instalments.index', 'types' => ['properties', 'energy', 'trading'], 'can' => 'instalments.view'],
        ['label' => 'Processing', 'icon' => 'bi-gear-wide-connected', 'route' => 'company.processing.index', 'types' => \App\Models\Company::FARM_UNIT_TYPES, 'can' => 'stock.view'],
        ['label' => 'Client farms', 'icon' => 'bi-geo-alt', 'route' => 'company.farms.index', 'types' => ['agric_services'], 'can' => 'farms.view'],
        ['label' => 'Vehicle register', 'icon' => 'bi-car-front', 'route' => 'company.fleet.vehicles.index', 'types' => ['automotive'], 'can' => 'fleet.view'],
        ['label' => 'Job cards', 'icon' => 'bi-clipboard-check', 'route' => 'company.jobcards.index', 'types' => ['automotive'], 'can' => 'service.view'],
        ['label' => 'Vehicle leasing', 'icon' => 'bi-key', 'route' => 'company.fleet.leases.index', 'types' => ['automotive'], 'can' => 'fleet.view'],
        ['label' => 'Logistics trips', 'icon' => 'bi-truck', 'route' => 'company.logistics.trips.index', 'types' => ['automotive'], 'can' => 'logistics.view'],
        ['label' => 'Sourcing requests', 'icon' => 'bi-search', 'route' => 'company.sourcing.index', 'types' => ['trading'], 'can' => 'procurement.view'],
        ['label' => 'Purchase orders', 'icon' => 'bi-bag-check', 'route' => 'company.purchase-orders.index', 'types' => array_merge(['trading'], \App\Models\Company::FARM_UNIT_TYPES), 'can' => 'procurement.view'],
        ['label' => 'Shipments', 'icon' => 'bi-truck-flatbed', 'route' => 'company.shipments.index', 'types' => ['trading'], 'can' => 'procurement.view'],
        ['label' => 'Exchange rates', 'icon' => 'bi-currency-exchange', 'route' => 'company.fx.index', 'types' => array_merge(['trading'], \App\Models\Company::FARM_UNIT_TYPES), 'can' => 'procurement.view'],
        ['label' => 'Helion dashboard', 'icon' => 'bi-speedometer', 'route' => 'company.helion.dashboard', 'types' => ['energy'], 'can' => 'stock.view'],
        ['label' => 'Service jobs', 'icon' => 'bi-tools', 'route' => 'company.service.index', 'types' => ['pharmacy', 'agric_services', 'automotive', 'energy'], 'can' => 'service.view'],
        ['label' => 'Ticket targets', 'icon' => 'bi-stopwatch', 'route' => 'company.service.targets', 'types' => ['pharmacy', 'agric_services', 'automotive', 'energy'], 'can' => 'service.manage'],
        ['label' => 'Service contracts', 'icon' => 'bi-arrow-repeat', 'route' => 'company.pharma.contracts.index', 'types' => ['pharmacy', 'agric_services', 'energy', 'automotive'], 'can' => 'contracts.view'],
        ['label' => 'Outreach', 'icon' => 'bi-people', 'route' => 'company.pharma.outreach.index', 'types' => ['pharmacy', 'agric_services'], 'can' => 'outreach.view'],
        ['label' => 'Documents', 'icon' => 'bi-folder2-open', 'route' => 'company.documents.index', 'can' => 'documents.view'],
        [
            'label' => 'Reports',
            'icon' => 'bi-graph-up',
            'route' => null,
            'can' => 'reports.view',
            'children' => [
                ['label' => 'Sales & profit', 'route' => 'company.reports.index'],
                ['label' => 'Leads', 'route' => 'company.reports.leads'],
                ['label' => 'Staff performance', 'route' => 'company.reports.staff'],
                ['label' => 'Receivables', 'route' => 'company.reports.receivables'],
                ['label' => 'Service', 'route' => 'company.reports.service', 'types' => ['pharmacy', 'agric_services', 'automotive', 'energy']],
            ],
        ],
        ['label' => 'Group units', 'icon' => 'bi-diagram-3', 'route' => 'company.group.index', 'adminOnly' => true, 'types' => ['farms']],
        [
            'label' => 'Operations',
            'icon' => 'bi-diagram-3',
            'route' => null,
            'children' => [
                ['label' => 'Properties', 'route' => 'company.properties.index', 'types' => ['properties']],
                ['label' => 'Leases', 'route' => 'company.leases.index', 'types' => ['properties']],
                // ACAS Homes (type properties) — S-Homes build
                ['label' => 'Sales inventory', 'route' => 'company.homes.units.index', 'types' => ['properties'], 'can' => 'homes.view'],
                ['label' => 'Unit reservations', 'route' => 'company.homes.reservations.index', 'types' => ['properties'], 'can' => 'homes.view'],
                ['label' => 'Joint ventures', 'route' => 'company.homes.jv.index', 'types' => ['properties'], 'can' => 'homes.view'],
                ['label' => 'Agent commissions', 'route' => 'company.homes.commissions.index', 'types' => ['properties'], 'can' => 'commissions.view'],
                // ['label' => 'Vehicles & bookings', 'route' => 'company.vehicles.index', 'types' => ['automotive']],
                ['label' => 'Stock', 'route' => 'company.stock-lots.index', 'types' => \App\Models\Company::STOCK_TRACKED_TYPES, 'can' => 'stock.view'],
                ['label' => 'Vehicle listings', 'route' => 'company.vehicle-listings.index', 'types' => ['automotive']],
                ['label' => 'Sales & rentals', 'route' => 'company.vehicle-transactions.index', 'types' => ['automotive']],

                ['label' => 'Payments', 'route' => 'company.payments.index', 'types' => ['automotive', 'hotel']],
                ['label' => 'Receipts', 'route' => 'company.receipts.index', 'types' => ['automotive', 'hotel']],

                ['label' => 'Pharmacy stock', 'route' => 'company.pharmacy-batches.index', 'types' => ['pharmacy'], 'can' => 'stock.view'],
                ['label' => 'Crop cycles', 'route' => 'company.crop-cycles.index', 'types' => array_merge(['farms', 'agric_services'], \App\Models\Company::FARM_UNIT_TYPES)],
                ['label' => 'Livestock', 'route' => 'company.livestock-batches.index', 'types' => array_merge(['farms', 'agric_services'], \App\Models\Company::FARM_UNIT_TYPES)],
                ['label' => 'Solar projects', 'route' => 'company.solar-projects.index', 'types' => ['energy']],
                ['label' => 'Engagements', 'route' => 'company.engagements.index', 'types' => array_merge(['agric_services', 'farms'], \App\Models\Company::FARM_UNIT_TYPES)],
                ['label' => 'Rooms',        'route' => 'company.hotel-rooms.index',  'types' => ['hotel']],
                ['label' => 'Reservations', 'route' => 'company.reservations.index', 'types' => ['hotel']],
                // Helion Dynamics (type energy). Needs the Helion routes enabled in routes/web.php.
                ['label' => 'Serial units & warranty', 'route' => 'company.helion.units.index', 'types' => ['energy'], 'can' => 'stock.view'],
                ['label' => 'Product details', 'route' => 'company.helion.products.index', 'types' => ['energy'], 'can' => 'products.manage'],
            ],
        ],
        [
            'label' => 'Team',
            'icon' => 'bi-person-badge',
            'route' => null,
            'children' => [
                ['label' => 'Staff', 'route' => 'company.staff.index', 'adminOnly' => true],
                ['label' => 'Staff roles', 'route' => 'company.staff-roles.index', 'can' => 'users.manage'],
                ['label' => 'Audit trail', 'route' => 'company.audit.index', 'can' => 'audit.view'],
                ['label' => 'Company settings', 'route' => 'company.settings.edit', 'adminOnly' => true],
            ],
        ],
    ],

];

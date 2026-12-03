<?php

use App\Http\Controllers\HelionDashboardController;
use App\Http\Controllers\ServiceTargetPageController;
use App\Http\Controllers\ServiceContractPageController;
use App\Http\Controllers\OutreachPageController;
use App\Http\Controllers\HomesUnitPageController;
use App\Http\Controllers\HomesReservationPageController;
use App\Http\Controllers\HomesJvPageController;
use App\Http\Controllers\HomesCommissionPageController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\CompanyAdminPageController;
use App\Http\Controllers\CompanyDashboardController;
use App\Http\Controllers\CompanyPageController;
use App\Http\Controllers\CompanySettingsPageController;
use App\Http\Controllers\ContactPageController;
use App\Http\Controllers\PharmacyBatchPageController;
use App\Http\Controllers\ProductPageController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\StaffPageController;
use App\Http\Controllers\SuperAdminDashboardController;
use App\Http\Controllers\SuperAdminPageController;
use App\Http\Controllers\SuperAdminReportPageController;
use App\Http\Controllers\ProductCategoryPageController;
use App\Http\Controllers\PipelinePageController;
use App\Http\Controllers\DealPageController;
use App\Http\Controllers\OrderPageController;
use App\Http\Controllers\PaymentPageController;
use App\Http\Controllers\ReceiptPageController;
use App\Http\Controllers\CropCyclePageController;
use App\Http\Controllers\LivestockBatchPageController;
use App\Http\Controllers\EngagementPageController;
use App\Http\Controllers\SolarProjectPageController;
use App\Http\Controllers\LeasePageController;
use App\Http\Controllers\PropertyPageController;
use App\Http\Controllers\VehicleListingPageController;
use App\Http\Controllers\VehicleTransactionPageController;
use App\Http\Controllers\StockLotPageController;

use App\Http\Controllers\HotelRoomPageController;
use App\Http\Controllers\ReservationPageController;
use App\Http\Controllers\FarmStockPageController;
use App\Http\Controllers\QuotationPageController;
use App\Http\Controllers\ExpensePageController;
use App\Http\Controllers\StaffRolePageController;
use App\Http\Controllers\AuditLogPageController;
use App\Http\Controllers\LeadPageController;
use App\Http\Controllers\DeliveryPageController;
use App\Http\Controllers\ReportPageController;
use App\Http\Controllers\GroupPageController;
// later phases (safe to import now; the classes only need to exist when you enable their routes)
use App\Http\Controllers\DocumentPageController;
use App\Http\Controllers\CustomerTimelineController;
use App\Http\Controllers\ServiceJobPageController;
use App\Http\Controllers\ServiceSetupPageController;
use App\Http\Controllers\InstalmentPageController;
use App\Http\Controllers\InsightReportPageController;
use App\Http\Controllers\HelionUnitPageController;
use App\Http\Controllers\HelionProductPageController;
use App\Http\Controllers\ExchangeRatePageController;
use App\Http\Controllers\SourcingRequestPageController;
use App\Http\Controllers\PurchaseOrderPageController;
use App\Http\Controllers\ShipmentPageController;
use App\Http\Controllers\ClientVehiclePageController;
use App\Http\Controllers\JobCardPageController;
use App\Http\Controllers\FleetLeasePageController;
use App\Http\Controllers\LogisticsTripPageController;
use App\Http\Controllers\FarmProfilePageController;
use App\Http\Controllers\ProcessingRunPageController;
use App\Http\Controllers\CreditNotePageController;
use App\Http\Controllers\ReminderPageController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Route::get('/', function () {
//     return auth()->check()
//         ? redirect(auth()->user()->dashboardUrl())
//         : redirect()->route('login');
// });

Route::get('/', function () {
    $user = Auth::user();

    if (! $user || ! method_exists($user, 'dashboardUrl')) {
        return redirect()->route('login');
    }

    return redirect($user->dashboardUrl());
});

/*
|--------------------------------------------------------------------------
| Guest routes — login + forgot/reset password
|--------------------------------------------------------------------------
| One login form for every role. Forgot-password is available to
| company admins and staff; super admin accounts are silently
| excluded (see PasswordResetLinkController) — their only recovery
| path is `php artisan admin:reset-password {email}`.
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

/*
|--------------------------------------------------------------------------
| Authenticated routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'active.user'])->group(function () {

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Change password — available to EVERY authenticated role,
    // including super admin, since it requires the current password
    // and isn't reachable by anyone who only has access to an inbox.
    // Change password is a modal in the shared header (see
    // layouts/app.blade.php) — no standalone edit page/route needed,
    // just the submission target.
    Route::put('/settings/password', [PasswordController::class, 'update'])->name('password.update');

    // Super admin: one dashboard, cross-company visibility.
    Route::middleware('super_admin')->prefix('super-admin')->name('super-admin.')->group(function () {
        Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('dashboard');

        Route::get('/companies', [CompanyPageController::class, 'index'])->name('companies.index');
        Route::post('/companies', [CompanyPageController::class, 'store'])->name('companies.store');
        Route::put('/companies/{company}', [CompanyPageController::class, 'update'])->name('companies.update');
        Route::delete('/companies/{company}', [CompanyPageController::class, 'destroy'])->name('companies.destroy');
        Route::patch('/companies/{company}/activate', [CompanyPageController::class, 'activate'])->name('companies.activate');

        Route::get('/company-admins', [CompanyAdminPageController::class, 'index'])->name('company-admins.index');
        Route::post('/company-admins', [CompanyAdminPageController::class, 'store'])->name('company-admins.store');
        Route::put('/company-admins/{company_admin}', [CompanyAdminPageController::class, 'update'])->name('company-admins.update');
        Route::delete('/company-admins/{company_admin}', [CompanyAdminPageController::class, 'destroy'])->name('company-admins.destroy');
        Route::patch('/company-admins/{company_admin}/activate', [CompanyAdminPageController::class, 'activate'])->name('company-admins.activate');

        Route::get('/super-admins', [SuperAdminPageController::class, 'index'])->name('super-admins.index');
        Route::post('/super-admins', [SuperAdminPageController::class, 'store'])->name('super-admins.store');
        Route::put('/super-admins/{admin}', [SuperAdminPageController::class, 'update'])->name('super-admins.update');
        Route::delete('/super-admins/{admin}', [SuperAdminPageController::class, 'destroy'])->name('super-admins.destroy');
        Route::patch('/super-admins/{admin}/activate', [SuperAdminPageController::class, 'activate'])->name('super-admins.activate');
        Route::get('/reports', [SuperAdminReportPageController::class, 'index'])->name('reports.index');
    });

    // Company dashboard — /{company-slug}/..., themed per company via
    // $company->themeKey(). ResolveCompanyTenant confirms the acting
    // user belongs to this company (or is super admin) before
    // anything below runs.
    Route::prefix('{company:slug}')->middleware('company.tenant')->name('company.')->group(function () {
        Route::get('/dashboard', [CompanyDashboardController::class, 'index'])->name('dashboard');

        Route::get('/contacts', [ContactPageController::class, 'index'])->name('contacts.index')->middleware('can:contacts.view');
        Route::post('/contacts', [ContactPageController::class, 'store'])->name('contacts.store')->middleware('can:contacts.manage');
        Route::put('/contacts/{contact}', [ContactPageController::class, 'update'])->name('contacts.update')->middleware('can:contacts.manage');
        Route::delete('/contacts/{contact}', [ContactPageController::class, 'destroy'])->name('contacts.destroy')->middleware('can:contacts.manage');
        Route::patch('/contacts/{contact}/restore', [ContactPageController::class, 'restore'])
            ->name('contacts.restore')->middleware('can:contacts.manage')
            ->withTrashed();

        Route::get('/pipelines', [PipelinePageController::class, 'index'])->name('pipelines.index')->middleware('can:deals.view');
        Route::post('/pipelines', [PipelinePageController::class, 'store'])->name('pipelines.store')->middleware('can:deals.manage');
        Route::put('/pipelines/{pipeline}', [PipelinePageController::class, 'update'])->name('pipelines.update')->middleware('can:deals.manage');
        Route::delete('/pipelines/{pipeline}', [PipelinePageController::class, 'destroy'])->name('pipelines.destroy')->middleware('can:deals.manage');
        Route::post('/pipelines/{pipeline}/stages', [PipelinePageController::class, 'storeStage'])->name('pipelines.stages.store')->middleware('can:deals.manage');
        Route::put('/pipelines/{pipeline}/stages/{stage}', [PipelinePageController::class, 'updateStage'])->name('pipelines.stages.update')->middleware('can:deals.manage');
        Route::delete('/pipelines/{pipeline}/stages/{stage}', [PipelinePageController::class, 'destroyStage'])->name('pipelines.stages.destroy')->middleware('can:deals.manage');
        Route::patch('/pipelines/{pipeline}/stages/{stage}/move', [PipelinePageController::class, 'moveStage'])->name('pipelines.stages.move')->middleware('can:deals.manage');

        Route::get('/deals', [DealPageController::class, 'index'])->name('deals.index')->middleware('can:deals.view');
        Route::post('/deals', [DealPageController::class, 'store'])->name('deals.store')->middleware('can:deals.manage');
        Route::put('/deals/{deal}', [DealPageController::class, 'update'])->name('deals.update')->middleware('can:deals.manage');

        Route::get('/orders', [OrderPageController::class, 'index'])->name('orders.index')->middleware('can:orders.view');
        Route::post('/orders', [OrderPageController::class, 'store'])->name('orders.store')->middleware('can:orders.manage');
        Route::put('/orders/{order}', [OrderPageController::class, 'update'])->name('orders.update')->middleware('can:orders.manage');

        Route::get('/payments', [PaymentPageController::class, 'index'])->name('payments.index')->middleware('can:payments.view');
        Route::post('/payments', [PaymentPageController::class, 'store'])->name('payments.store')->middleware('can:payments.record');
        Route::patch('/payments/{payment}/void', [PaymentPageController::class, 'void'])->name('payments.void')->middleware('can:receipts.void');

        Route::post('crop-cycles/{crop_cycle}/to-stock', [FarmStockPageController::class, 'fromCropCycle'])->name('crop-cycles.to-stock')->middleware('can:stock.manage');
        Route::post('livestock-batches/{livestock_batch}/to-stock', [FarmStockPageController::class, 'fromLivestockBatch'])->name('livestock-batches.to-stock')->middleware('can:stock.manage');

        Route::get('/products', [ProductPageController::class, 'index'])->name('products.index');
        Route::post('/products', [ProductPageController::class, 'store'])->name('products.store')->middleware('can:products.manage');
        Route::put('/products/{product}', [ProductPageController::class, 'update'])->name('products.update')->middleware('can:products.manage');
        Route::delete('/products/{product}', [ProductPageController::class, 'destroy'])->name('products.destroy')->middleware('can:products.manage');
        Route::patch('/products/{product}/activate', [ProductPageController::class, 'activate'])->name('products.activate')->middleware('can:products.manage');

        Route::get('/product-categories', [ProductCategoryPageController::class, 'index'])->name('product-categories.index');
        Route::post('/product-categories', [ProductCategoryPageController::class, 'store'])->name('product-categories.store')->middleware('can:products.manage');
        Route::put('/product-categories/{product_category}', [ProductCategoryPageController::class, 'update'])->name('product-categories.update')->middleware('can:products.manage');
        Route::delete('/product-categories/{product_category}', [ProductCategoryPageController::class, 'destroy'])->name('product-categories.destroy')->middleware('can:products.manage');

        Route::get('/stock', [StockLotPageController::class, 'index'])->name('stock-lots.index')->middleware('can:stock.view');
        Route::post('/stock', [StockLotPageController::class, 'store'])->name('stock-lots.store')->middleware('can:stock.manage');
        Route::put('/stock/{stock_lot}', [StockLotPageController::class, 'update'])->name('stock-lots.update')->middleware('can:stock.manage');

        Route::get('/pharmacy-batches', [PharmacyBatchPageController::class, 'index'])->name('pharmacy-batches.index')->middleware('can:stock.view');
        Route::post('/pharmacy-batches', [PharmacyBatchPageController::class, 'store'])->name('pharmacy-batches.store')->middleware('can:stock.manage');
        Route::put('/pharmacy-batches/{pharmacy_batch}', [PharmacyBatchPageController::class, 'update'])->name('pharmacy-batches.update')->middleware('can:stock.manage');

        Route::get('/receipts', [ReceiptPageController::class, 'index'])->name('receipts.index')->middleware('can:payments.view');


        Route::get('/crop-cycles', [CropCyclePageController::class, 'index'])->name('crop-cycles.index');
        Route::post('/crop-cycles', [CropCyclePageController::class, 'store'])->name('crop-cycles.store');
        Route::put('/crop-cycles/{crop_cycle}', [CropCyclePageController::class, 'update'])->name('crop-cycles.update');

        Route::get('/livestock-batches', [LivestockBatchPageController::class, 'index'])->name('livestock-batches.index');
        Route::post('/livestock-batches', [LivestockBatchPageController::class, 'store'])->name('livestock-batches.store');
        Route::put('/livestock-batches/{livestock_batch}', [LivestockBatchPageController::class, 'update'])->name('livestock-batches.update');


        Route::get('/engagements', [EngagementPageController::class, 'index'])->name('engagements.index');
        Route::post('/engagements', [EngagementPageController::class, 'store'])->name('engagements.store');
        Route::put('/engagements/{engagement}', [EngagementPageController::class, 'update'])->name('engagements.update');


        Route::get('/solar-projects', [SolarProjectPageController::class, 'index'])->name('solar-projects.index');
        Route::post('/solar-projects', [SolarProjectPageController::class, 'store'])->name('solar-projects.store');
        Route::put('/solar-projects/{solar_project}', [SolarProjectPageController::class, 'update'])->name('solar-projects.update');
        Route::post('/solar-projects/{solar_project}/surveys', [SolarProjectPageController::class, 'storeSurvey'])->name('solar-projects.surveys.store');
        Route::put('/solar-projects/{solar_project}/surveys/{survey}', [SolarProjectPageController::class, 'updateSurvey'])->name('solar-projects.surveys.update');

        Route::get('/properties', [PropertyPageController::class, 'index'])->name('properties.index');
        Route::post('/properties', [PropertyPageController::class, 'store'])->name('properties.store');
        Route::put('/properties/{property}', [PropertyPageController::class, 'update'])->name('properties.update');
        Route::post('/properties/{property}/units', [PropertyPageController::class, 'storeUnit'])->name('properties.units.store');
        Route::put('/properties/{property}/units/{unit}', [PropertyPageController::class, 'updateUnit'])->name('properties.units.update');

        Route::get('/leases', [LeasePageController::class, 'index'])->name('leases.index');
        Route::post('/leases', [LeasePageController::class, 'store'])->name('leases.store');
        Route::put('/leases/{lease}', [LeasePageController::class, 'update'])->name('leases.update');

        Route::get('/vehicle-listings', [VehicleListingPageController::class, 'index'])->name('vehicle-listings.index');
        Route::post('/vehicle-listings', [VehicleListingPageController::class, 'store'])->name('vehicle-listings.store');
        Route::put('/vehicle-listings/{vehicle_listing}', [VehicleListingPageController::class, 'update'])->name('vehicle-listings.update');

        Route::get('/vehicle-transactions', [VehicleTransactionPageController::class, 'index'])->name('vehicle-transactions.index');
        Route::post('/vehicle-transactions', [VehicleTransactionPageController::class, 'store'])->name('vehicle-transactions.store');
        Route::put('/vehicle-transactions/{order}', [VehicleTransactionPageController::class, 'update'])->name('vehicle-transactions.update');
        Route::patch('/vehicle-transactions/{order}/return', [VehicleTransactionPageController::class, 'markReturned'])->name('vehicle-transactions.return');

        Route::get('/hotel-rooms', [HotelRoomPageController::class, 'index'])->name('hotel-rooms.index');
        Route::post('/hotel-rooms', [HotelRoomPageController::class, 'store'])->name('hotel-rooms.store');
        Route::put('/hotel-rooms/{hotel_room}', [HotelRoomPageController::class, 'update'])->name('hotel-rooms.update');

        Route::get('/reservations', [ReservationPageController::class, 'index'])->name('reservations.index');
        Route::post('/reservations', [ReservationPageController::class, 'store'])->name('reservations.store');
        Route::put('/reservations/{order}', [ReservationPageController::class, 'update'])->name('reservations.update');
        Route::patch('/reservations/{order}/cancel', [ReservationPageController::class, 'cancel'])->name('reservations.cancel');

        Route::get('quotations', [QuotationPageController::class, 'index'])->name('quotations.index')->middleware('can:quotations.view');
        Route::post('quotations', [QuotationPageController::class, 'store'])->name('quotations.store')->middleware('can:quotations.manage');
        Route::put('quotations/{quotation}', [QuotationPageController::class, 'update'])->name('quotations.update')->middleware('can:quotations.manage');
        Route::post('quotations/{quotation}/submit', [QuotationPageController::class, 'submit'])->name('quotations.submit')->middleware('can:quotations.manage');
        Route::post('quotations/{quotation}/send', [QuotationPageController::class, 'send'])->name('quotations.send')->middleware('can:quotations.manage');
        Route::post('quotations/{quotation}/accept', [QuotationPageController::class, 'accept'])->name('quotations.accept')->middleware('can:quotations.manage');
        Route::post('quotations/{quotation}/decline', [QuotationPageController::class, 'decline'])->name('quotations.decline')->middleware('can:quotations.manage');
        Route::post('quotations/{quotation}/convert', [QuotationPageController::class, 'convert'])->name('quotations.convert')->middleware('can:quotations.manage');
        Route::post('quotations/{quotation}/approve', [QuotationPageController::class, 'approve'])->name('quotations.approve')->middleware('can:quotations.approve');
        Route::post('quotations/{quotation}/reject', [QuotationPageController::class, 'reject'])->name('quotations.reject')->middleware('can:quotations.approve');

        Route::get('expenses', [ExpensePageController::class, 'index'])->name('expenses.index')->middleware('can:expenses.view');
        Route::post('expenses', [ExpensePageController::class, 'store'])->name('expenses.store')->middleware('can:expenses.manage');
        Route::put('expenses/{expense}', [ExpensePageController::class, 'update'])->name('expenses.update')->middleware('can:expenses.manage');
        Route::post('expenses/{expense}/void', [ExpensePageController::class, 'void'])->name('expenses.void')->middleware('can:expenses.void');

        Route::get('staff-roles', [StaffRolePageController::class, 'index'])->name('staff-roles.index')->middleware('can:users.manage');
        Route::put('staff-roles/{user}', [StaffRolePageController::class, 'update'])->name('staff-roles.update')->middleware('can:users.manage');
        Route::get('audit', [AuditLogPageController::class, 'index'])->name('audit.index')->middleware('can:audit.view');

        // ---- Farms update: customer profile, cancel order, deliveries, reports, group ----
        Route::get('/contacts/{contact}', [ContactPageController::class, 'show'])->name('contacts.show')->middleware('can:contacts.view');
        Route::post('/orders/{order}/cancel', [OrderPageController::class, 'cancel'])->name('orders.cancel')->middleware('can:orders.manage');
        Route::get('/deliveries', [DeliveryPageController::class, 'index'])->name('deliveries.index')->middleware('can:deliveries.manage');
        Route::put('/deliveries/{delivery}', [DeliveryPageController::class, 'update'])->name('deliveries.update')->middleware('can:deliveries.manage');
        Route::get('/reports', [ReportPageController::class, 'index'])->name('reports.index')->middleware('can:reports.view');
        // the group page checks "super admin or company admin" itself
        Route::get('/group', [GroupPageController::class, 'index'])->name('group.index');

        // ---- S4 Leads and follow-ups ----
        Route::get('/leads', [LeadPageController::class, 'index'])->name('leads.index')->middleware('can:deals.view');
        Route::post('/leads', [LeadPageController::class, 'store'])->name('leads.store')->middleware('can:deals.manage');
        Route::put('/leads/{deal}', [LeadPageController::class, 'update'])->name('leads.update')->middleware('can:deals.manage');
        Route::post('/leads/{deal}/activity', [LeadPageController::class, 'activity'])->name('leads.activity')->middleware('can:deals.manage');

        Route::get('/documents', [DocumentPageController::class, 'index'])->name('documents.index')->middleware('can:documents.view');
        Route::post('/documents', [DocumentPageController::class, 'store'])->name('documents.store')->middleware('can:documents.upload');
        Route::get('/documents/{document}/download', [DocumentPageController::class, 'download'])->name('documents.download')->middleware('can:documents.view');
        Route::delete('/documents/{document}', [DocumentPageController::class, 'destroy'])->name('documents.destroy')->middleware('can:documents.delete');
        Route::post('/contacts/{contact}/timeline', [CustomerTimelineController::class, 'store'])->name('contacts.timeline.store')->middleware('can:contacts.manage');

        Route::get('/service', [ServiceJobPageController::class, 'index'])->name('service.index')->middleware('can:service.view');
        Route::post('/service', [ServiceJobPageController::class, 'store'])->name('service.store')->middleware('can:service.manage');
        Route::put('/service/{job}', [ServiceJobPageController::class, 'update'])->name('service.update')->middleware('can:service.manage');
        Route::post('/service/sites', [ServiceJobPageController::class, 'storeSite'])->name('service.sites.store')->middleware('can:service.manage');
        Route::get('/service/setup', [ServiceSetupPageController::class, 'index'])->name('service.setup')->middleware('can:service.manage');
        Route::post('/service/setup/categories', [ServiceSetupPageController::class, 'storeCategory'])->name('service.categories.store')->middleware('can:service.manage');
        Route::put('/service/setup/categories/{category}', [ServiceSetupPageController::class, 'updateCategory'])->name('service.categories.update')->middleware('can:service.manage');
        Route::post('/service/setup/statuses', [ServiceSetupPageController::class, 'storeStatus'])->name('service.statuses.store')->middleware('can:service.manage');
        Route::put('/service/setup/statuses/{status}', [ServiceSetupPageController::class, 'updateStatus'])->name('service.statuses.update')->middleware('can:service.manage');

        Route::get('/instalments', [InstalmentPageController::class, 'index'])->name('instalments.index')->middleware('can:instalments.view');
        Route::get('/instalments/preview', [InstalmentPageController::class, 'preview'])->name('instalments.preview')->middleware('can:instalments.manage');
        Route::post('/instalments', [InstalmentPageController::class, 'store'])->name('instalments.store')->middleware('can:instalments.manage');
        Route::post('/instalments/plans', [InstalmentPageController::class, 'storePlan'])->name('instalments.plans.store')->middleware('can:instalments.manage');
        Route::put('/instalments/plans/{plan}', [InstalmentPageController::class, 'updatePlan'])->name('instalments.plans.update')->middleware('can:instalments.manage');

        Route::get('/reports/insights/{report}', [InsightReportPageController::class, 'show'])
            ->whereIn('report', ['leads', 'staff', 'receivables', 'service'])->name('reports.insights')->middleware('can:reports.view');
        // one named route per report, so the sidebar can link to each (the menu cannot pass parameters)
        foreach (['leads', 'staff', 'receivables', 'service'] as $r) {
            Route::get('/reports/' . $r, [InsightReportPageController::class, 'show'])->defaults('report', $r)->name('reports.' . $r)->middleware('can:reports.view');
        }

        // ---- ACAS Homes (company type "properties") ----
        Route::get('/homes/units', [HomesUnitPageController::class, 'index'])->name('homes.units.index')->middleware('can:homes.view');
        Route::post('/homes/units', [HomesUnitPageController::class, 'store'])->name('homes.units.store')->middleware('can:homes.manage');
        Route::put('/homes/units/{unit}', [HomesUnitPageController::class, 'update'])->name('homes.units.update')->middleware('can:homes.manage');
        Route::patch('/homes/units/{unit}/handover', [HomesUnitPageController::class, 'handover'])->name('homes.units.handover')->middleware('can:homes.manage');

        Route::get('/homes/reservations', [HomesReservationPageController::class, 'index'])->name('homes.reservations.index')->middleware('can:homes.view');
        Route::post('/homes/reservations', [HomesReservationPageController::class, 'store'])->name('homes.reservations.store')->middleware('can:homes.manage');
        Route::patch('/homes/reservations/{reservation}/confirm', [HomesReservationPageController::class, 'confirm'])->name('homes.reservations.confirm')->middleware('can:homes.manage');
        Route::patch('/homes/reservations/{reservation}/extend', [HomesReservationPageController::class, 'extend'])->name('homes.reservations.extend')->middleware('can:homes.extend');
        Route::patch('/homes/reservations/{reservation}/cancel', [HomesReservationPageController::class, 'cancel'])->name('homes.reservations.cancel')->middleware('can:homes.manage');
        Route::post('/homes/reservations/{reservation}/sell', [HomesReservationPageController::class, 'sell'])->name('homes.reservations.sell')->middleware('can:homes.manage');

        Route::get('/homes/jv', [HomesJvPageController::class, 'index'])->name('homes.jv.index')->middleware('can:homes.view');
        Route::post('/homes/jv', [HomesJvPageController::class, 'store'])->name('homes.jv.store')->middleware('can:jv.manage');
        Route::put('/homes/jv/{agreement}', [HomesJvPageController::class, 'update'])->name('homes.jv.update')->middleware('can:jv.manage');
        Route::post('/homes/jv/{agreement}/allocate', [HomesJvPageController::class, 'allocate'])->name('homes.jv.allocate')->middleware('can:jv.manage');
        Route::delete('/homes/jv/{agreement}/allocations/{allocation}', [HomesJvPageController::class, 'release'])->name('homes.jv.release')->middleware('can:jv.manage');

        Route::get('/homes/commissions', [HomesCommissionPageController::class, 'index'])->name('homes.commissions.index')->middleware('can:commissions.view');
        Route::put('/homes/commissions/{commission}', [HomesCommissionPageController::class, 'update'])->name('homes.commissions.update')->middleware('can:commissions.manage');
        Route::patch('/homes/commissions/{commission}/approve', [HomesCommissionPageController::class, 'approve'])->name('homes.commissions.approve')->middleware('can:commissions.manage');
        Route::patch('/homes/commissions/{commission}/pay', [HomesCommissionPageController::class, 'pay'])->name('homes.commissions.pay')->middleware('can:commissions.manage');
        Route::patch('/homes/commissions/{commission}/cancel', [HomesCommissionPageController::class, 'cancel'])->name('homes.commissions.cancel')->middleware('can:commissions.manage');

        // ---- ACAS Pharmaceutical: service contracts and outreach ----
        Route::get('/pharma/contracts', [ServiceContractPageController::class, 'index'])->name('pharma.contracts.index')->middleware('can:contracts.view');
        Route::post('/pharma/contracts', [ServiceContractPageController::class, 'store'])->name('pharma.contracts.store')->middleware('can:contracts.manage');
        Route::post('/pharma/contracts/bill-due', [ServiceContractPageController::class, 'billDue'])->name('pharma.contracts.bill-due')->middleware('can:contracts.manage');
        Route::put('/pharma/contracts/{contract}', [ServiceContractPageController::class, 'update'])->name('pharma.contracts.update')->middleware('can:contracts.manage');
        Route::post('/pharma/contracts/{contract}/bill', [ServiceContractPageController::class, 'bill'])->name('pharma.contracts.bill')->middleware('can:contracts.manage');
        Route::patch('/pharma/contracts/{contract}/status', [ServiceContractPageController::class, 'status'])->name('pharma.contracts.status')->middleware('can:contracts.manage');

        Route::get('/pharma/outreach', [OutreachPageController::class, 'index'])->name('pharma.outreach.index')->middleware('can:outreach.view');
        Route::post('/pharma/outreach', [OutreachPageController::class, 'store'])->name('pharma.outreach.store')->middleware('can:outreach.manage');
        Route::get('/pharma/outreach/{programme}', [OutreachPageController::class, 'show'])->name('pharma.outreach.show')->middleware('can:outreach.view');
        Route::put('/pharma/outreach/{programme}', [OutreachPageController::class, 'update'])->name('pharma.outreach.update')->middleware('can:outreach.manage');
        Route::post('/pharma/outreach/{programme}/beneficiaries', [OutreachPageController::class, 'addBeneficiaries'])->name('pharma.outreach.beneficiaries.store')->middleware('can:outreach.manage');
        Route::delete('/pharma/outreach/{programme}/beneficiaries/{beneficiary}', [OutreachPageController::class, 'removeBeneficiary'])->name('pharma.outreach.beneficiaries.remove')->middleware('can:outreach.manage');
        Route::post('/pharma/outreach/{programme}/services', [OutreachPageController::class, 'addService'])->name('pharma.outreach.services.store')->middleware('can:outreach.manage');
        Route::post('/pharma/outreach/{programme}/invoice', [OutreachPageController::class, 'invoice'])->name('pharma.outreach.invoice')->middleware('can:outreach.manage');
        Route::get('/pharma/outreach/{programme}/export', [OutreachPageController::class, 'export'])->name('pharma.outreach.export')->middleware('can:outreach.view');

        // ---- Helion remainder: dashboard and ticket target times ----
        // Reminders: late payments, follow-ups, contracts, vehicle dates, late jobs
        Route::get('/reminders', [ReminderPageController::class, 'index'])->name('reminders.index')->middleware('can:orders.view');
        Route::post('/reminders/orders/{order}', [ReminderPageController::class, 'log'])->name('reminders.log')->middleware('can:orders.view');

        // Customer returns and credit notes
        Route::get('/returns', [CreditNotePageController::class, 'index'])->name('returns.index')->middleware('can:orders.view');
        Route::get('/returns/{note}', [CreditNotePageController::class, 'show'])->name('returns.show')->middleware('can:orders.view');
        Route::get('/orders/{order}/return', [CreditNotePageController::class, 'create'])->name('returns.create')->middleware('can:returns.manage');
        Route::post('/orders/{order}/return', [CreditNotePageController::class, 'store'])->name('returns.store')->middleware('can:returns.manage');

        // ACAS Farms units: processing raw stock into finished goods
        Route::get('/processing', [ProcessingRunPageController::class, 'index'])->name('processing.index')->middleware('can:stock.view');
        Route::post('/processing', [ProcessingRunPageController::class, 'store'])->name('processing.store')->middleware('can:stock.manage');

        // UFDB Agric Services: client farms with officer, costs and performance
        Route::get('/farms', [FarmProfilePageController::class, 'index'])->name('farms.index')->middleware('can:farms.view');
        Route::post('/farms', [FarmProfilePageController::class, 'store'])->name('farms.store')->middleware('can:farms.manage');
        Route::get('/farms/{farm}', [FarmProfilePageController::class, 'show'])->name('farms.show')->middleware('can:farms.view');
        Route::put('/farms/{farm}', [FarmProfilePageController::class, 'update'])->name('farms.update')->middleware('can:farms.manage');
        Route::post('/farms/{farm}/costs', [FarmProfilePageController::class, 'addCost'])->name('farms.costs.store')->middleware('can:farms.manage');
        Route::delete('/farms/{farm}/costs/{cost}', [FarmProfilePageController::class, 'deleteCost'])->name('farms.costs.destroy')->middleware('can:farms.manage');
        Route::post('/farms/{farm}/performance', [FarmProfilePageController::class, 'addPerformance'])->name('farms.performance.store')->middleware('can:farms.manage');
        Route::delete('/farms/{farm}/performance/{record}', [FarmProfilePageController::class, 'deletePerformance'])->name('farms.performance.destroy')->middleware('can:farms.manage');

        // T & T Prime Ventures (automotive): vehicle register, job cards, leasing, logistics
        Route::get('/fleet/vehicles', [ClientVehiclePageController::class, 'index'])->name('fleet.vehicles.index')->middleware('can:fleet.view');
        Route::post('/fleet/vehicles', [ClientVehiclePageController::class, 'store'])->name('fleet.vehicles.store')->middleware('can:fleet.manage');
        Route::get('/fleet/vehicles/{vehicle}', [ClientVehiclePageController::class, 'show'])->name('fleet.vehicles.show')->middleware('can:fleet.view');
        Route::put('/fleet/vehicles/{vehicle}', [ClientVehiclePageController::class, 'update'])->name('fleet.vehicles.update')->middleware('can:fleet.manage');

        Route::get('/fleet/leases', [FleetLeasePageController::class, 'index'])->name('fleet.leases.index')->middleware('can:fleet.view');
        Route::post('/fleet/leases', [FleetLeasePageController::class, 'store'])->name('fleet.leases.store')->middleware('can:fleet.manage');
        Route::post('/fleet/leases/{lease}/bill', [FleetLeasePageController::class, 'bill'])->name('fleet.leases.bill')->middleware('can:fleet.manage');
        Route::post('/fleet/leases/{lease}/end', [FleetLeasePageController::class, 'end'])->name('fleet.leases.end')->middleware('can:fleet.manage');

        Route::get('/jobcards', [JobCardPageController::class, 'index'])->name('jobcards.index')->middleware('can:service.view');
        Route::get('/jobcards/{job}', [JobCardPageController::class, 'show'])->name('jobcards.show')->middleware('can:service.view');
        Route::post('/jobcards/{job}/vehicle', [JobCardPageController::class, 'setVehicle'])->name('jobcards.vehicle')->middleware('can:service.manage');
        Route::post('/jobcards/{job}/lines', [JobCardPageController::class, 'addLine'])->name('jobcards.lines.store')->middleware('can:service.manage');
        Route::delete('/jobcards/{job}/lines/{line}', [JobCardPageController::class, 'removeLine'])->name('jobcards.lines.destroy')->middleware('can:service.manage');
        Route::post('/jobcards/{job}/bill', [JobCardPageController::class, 'bill'])->name('jobcards.bill')->middleware('can:service.manage');

        Route::get('/logistics/trips', [LogisticsTripPageController::class, 'index'])->name('logistics.trips.index')->middleware('can:logistics.view');
        Route::post('/logistics/trips', [LogisticsTripPageController::class, 'store'])->name('logistics.trips.store')->middleware('can:logistics.manage');
        Route::put('/logistics/trips/{trip}/status', [LogisticsTripPageController::class, 'status'])->name('logistics.trips.status')->middleware('can:logistics.manage');
        Route::post('/logistics/trips/{trip}/invoice', [LogisticsTripPageController::class, 'invoice'])->name('logistics.trips.invoice')->middleware('can:logistics.manage');

        // Kezong trading: sourcing, purchase orders, shipments, exchange rates
        Route::get('/exchange-rates', [ExchangeRatePageController::class, 'index'])->name('fx.index')->middleware('can:procurement.view');
        Route::post('/exchange-rates', [ExchangeRatePageController::class, 'store'])->name('fx.store')->middleware('can:procurement.manage');
        Route::delete('/exchange-rates/{rate}', [ExchangeRatePageController::class, 'destroy'])->name('fx.destroy')->middleware('can:procurement.manage');

        Route::get('/sourcing', [SourcingRequestPageController::class, 'index'])->name('sourcing.index')->middleware('can:procurement.view');
        Route::post('/sourcing', [SourcingRequestPageController::class, 'store'])->name('sourcing.store')->middleware('can:procurement.manage');
        Route::get('/sourcing/{sourcing}', [SourcingRequestPageController::class, 'show'])->name('sourcing.show')->middleware('can:procurement.view');
        Route::put('/sourcing/{sourcing}', [SourcingRequestPageController::class, 'update'])->name('sourcing.update')->middleware('can:procurement.manage');
        Route::post('/sourcing/{sourcing}/quotes', [SourcingRequestPageController::class, 'addQuote'])->name('sourcing.quotes.store')->middleware('can:procurement.manage');
        Route::post('/sourcing/{sourcing}/quotes/{quote}/choose', [SourcingRequestPageController::class, 'chooseQuote'])->name('sourcing.choose')->middleware('can:procurement.manage');
        Route::post('/sourcing/{sourcing}/order', [SourcingRequestPageController::class, 'createOrder'])->name('sourcing.order')->middleware('can:procurement.manage');
        Route::post('/sourcing/{sourcing}/purchase-order', [SourcingRequestPageController::class, 'raisePo'])->name('sourcing.po')->middleware('can:procurement.manage');

        Route::get('/purchase-orders', [PurchaseOrderPageController::class, 'index'])->name('purchase-orders.index')->middleware('can:procurement.view');
        Route::post('/purchase-orders', [PurchaseOrderPageController::class, 'store'])->name('purchase-orders.store')->middleware('can:procurement.manage');
        Route::get('/purchase-orders/{po}', [PurchaseOrderPageController::class, 'show'])->name('purchase-orders.show')->middleware('can:procurement.view');
        Route::post('/purchase-orders/{po}/place', [PurchaseOrderPageController::class, 'place'])->name('purchase-orders.place')->middleware('can:procurement.manage');
        Route::post('/purchase-orders/{po}/costs', [PurchaseOrderPageController::class, 'addCost'])->name('purchase-orders.costs.store')->middleware('can:procurement.manage');
        Route::post('/purchase-orders/{po}/payments', [PurchaseOrderPageController::class, 'addPayment'])->name('purchase-orders.payments.store')->middleware('can:procurement.manage');
        Route::post('/purchase-orders/{po}/receive', [PurchaseOrderPageController::class, 'receive'])->name('purchase-orders.receive')->middleware('can:procurement.manage');
        Route::post('/purchase-orders/{po}/cancel', [PurchaseOrderPageController::class, 'cancel'])->name('purchase-orders.cancel')->middleware('can:procurement.manage');

        Route::get('/shipments', [ShipmentPageController::class, 'index'])->name('shipments.index')->middleware('can:procurement.view');
        Route::post('/shipments', [ShipmentPageController::class, 'store'])->name('shipments.store')->middleware('can:procurement.manage');
        Route::get('/shipments/{shipment}', [ShipmentPageController::class, 'show'])->name('shipments.show')->middleware('can:procurement.view');
        Route::put('/shipments/{shipment}', [ShipmentPageController::class, 'update'])->name('shipments.update')->middleware('can:procurement.manage');
        Route::post('/shipments/{shipment}/documents', [ShipmentPageController::class, 'upload'])->name('shipments.docs.store')->middleware('can:procurement.manage');
        Route::get('/shipments/{shipment}/documents/{doc}', [ShipmentPageController::class, 'download'])->name('shipments.docs.download')->middleware('can:procurement.view');
        Route::delete('/shipments/{shipment}/documents/{doc}', [ShipmentPageController::class, 'destroyDoc'])->name('shipments.docs.destroy')->middleware('can:procurement.manage');

        Route::get('/helion/dashboard', [HelionDashboardController::class, 'index'])->name('helion.dashboard')->middleware('can:stock.view');
        Route::get('/service/targets', [ServiceTargetPageController::class, 'index'])->name('service.targets')->middleware('can:service.manage');
        Route::put('/service/targets', [ServiceTargetPageController::class, 'update'])->name('service.targets.update')->middleware('can:service.manage');

        Route::get('/helion/units', [HelionUnitPageController::class, 'index'])->name('helion.units.index')->middleware('can:stock.view');
        Route::post('/helion/units/receive', [HelionUnitPageController::class, 'receive'])->name('helion.units.receive')->middleware('can:stock.manage');
        Route::post('/helion/units/assign', [HelionUnitPageController::class, 'assign'])->name('helion.units.assign')->middleware('can:stock.manage');
        Route::put('/helion/units/{unit}/status', [HelionUnitPageController::class, 'status'])->name('helion.units.status')->middleware('can:stock.manage');
        Route::get('/helion/products', [HelionProductPageController::class, 'index'])->name('helion.products.index')->middleware('can:products.manage');
        Route::put('/helion/products/{product}', [HelionProductPageController::class, 'update'])->name('helion.products.update')->middleware('can:products.manage');

        // Admin-only within this company — plain staff manage their
        // own work (contacts, deals, etc.) but not the team roster or
        // company-wide settings like payment rules.
        Route::middleware('company_admin')->group(function () {
            Route::get('/staff', [StaffPageController::class, 'index'])->name('staff.index');
            Route::post('/staff', [StaffPageController::class, 'store'])->name('staff.store');
            Route::put('/staff/{staff}', [StaffPageController::class, 'update'])->name('staff.update');
            Route::delete('/staff/{staff}', [StaffPageController::class, 'destroy'])->name('staff.destroy');
            Route::patch('/staff/{staff}/activate', [StaffPageController::class, 'activate'])->name('staff.activate');

            Route::get('/settings', [CompanySettingsPageController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [CompanySettingsPageController::class, 'update'])->name('settings.update');
        });
    });
});

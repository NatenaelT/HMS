<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Commercial\CommercialController;
use App\Http\Controllers\Dev\SimulatorController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Platform\PlatformAddonController;
use App\Http\Controllers\Platform\PlatformAuditController;
use App\Http\Controllers\Platform\PlatformBillingDashboardController;
use App\Http\Controllers\Platform\PlatformBrandingController;
use App\Http\Controllers\Platform\PlatformChapaController;
use App\Http\Controllers\Platform\PlatformCmsController;
use App\Http\Controllers\Platform\PlatformDashboardController;
use App\Http\Controllers\Platform\PlatformDomainController;
use App\Http\Controllers\Platform\PlatformHealthController;
use App\Http\Controllers\Platform\PlatformMasterDataController;
use App\Http\Controllers\Platform\PlatformModuleController;
use App\Http\Controllers\Platform\PlatformPackageController;
use App\Http\Controllers\Platform\PlatformPlanController;
use App\Http\Controllers\Platform\PlatformProvisioningController;
use App\Http\Controllers\Platform\PlatformSalesController;
use App\Http\Controllers\Platform\PlatformSubscriptionController;
use App\Http\Controllers\Platform\PlatformSupportController;
use App\Http\Controllers\Platform\PlatformTenantController;
use App\Http\Controllers\Platform\PlatformUserController;
use App\Http\Controllers\Public\DeliveryTrackingController;
use App\Http\Controllers\Public\PublicPortalController;
use App\Http\Controllers\Public\QrOrderController;
use App\Http\Controllers\Tenant\AnalyticsController;
use App\Http\Controllers\Tenant\BarController;
use App\Http\Controllers\Tenant\BillingController;
use App\Http\Controllers\Tenant\BrandingController;
use App\Http\Controllers\Tenant\BudgetController;
use App\Http\Controllers\Tenant\BusinessConfigController;
use App\Http\Controllers\Tenant\BusinessProfileController;
use App\Http\Controllers\Tenant\CmsController;
use App\Http\Controllers\Tenant\ComplianceController;
use App\Http\Controllers\Tenant\ConciergeController;
use App\Http\Controllers\Tenant\CrmController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\DeliveryController;
use App\Http\Controllers\Tenant\DeviceController;
use App\Http\Controllers\Tenant\DomainController;
use App\Http\Controllers\Tenant\FinanceController;
use App\Http\Controllers\Tenant\FixedAssetController;
use App\Http\Controllers\Tenant\FleetController;
use App\Http\Controllers\Tenant\FloorController;
use App\Http\Controllers\Tenant\FoodSafetyController;
use App\Http\Controllers\Tenant\FrontDeskController;
use App\Http\Controllers\Tenant\HrController;
use App\Http\Controllers\Tenant\InventoryController;
use App\Http\Controllers\Tenant\KdsController;
use App\Http\Controllers\Tenant\LaundryController;
use App\Http\Controllers\Tenant\MaintenanceController;
use App\Http\Controllers\Tenant\MenuCostController;
use App\Http\Controllers\Tenant\MinibarController;
use App\Http\Controllers\Tenant\ModuleController;
use App\Http\Controllers\Tenant\OnboardingController;
use App\Http\Controllers\Tenant\PosController;
use App\Http\Controllers\Tenant\ReceiptController;
use App\Http\Controllers\Tenant\ReceivablesController;
use App\Http\Controllers\Tenant\RecreationController;
use App\Http\Controllers\Tenant\ReservationController;
use App\Http\Controllers\Tenant\RestaurantReportController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\RoomServiceController;
use App\Http\Controllers\Tenant\SecurityController;
use App\Http\Controllers\Tenant\SpaController;
use App\Http\Controllers\Tenant\StaffController;
use App\Http\Controllers\Tenant\SupportController;
use App\Http\Controllers\Tenant\SustainabilityController;
use App\Http\Controllers\Tenant\TaxController;
use App\Http\Controllers\Tenant\TenantAddonController;
use App\Http\Controllers\Tenant\TranslationController;
use App\Http\Controllers\Tenant\TreasuryController;
use App\Http\Controllers\Tenant\VipController;
use App\Http\Controllers\Tenant\WebsiteBuilderController;
use App\Http\Controllers\Tenant\WorkforceController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('home');

// Session auth (minimal; MFA for privileged roles is a later slice).
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

// Self-service business signup (throttled to deter abuse).
Route::get('/register', [RegisterController::class, 'show'])->name('register');
Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1')->name('register.store');

// Personal locale selection (LOC-02).
Route::post('/locale', [LandingController::class, 'setLocale'])->name('locale.set')
    ->middleware(['auth', 'tenant.member']);

// Public commercial website (hospitality.betanor.et) — no auth. Marketing copy
// from the platform CMS; pricing built live from published plans (spec §3/§4).
Route::get('/welcome', [CommercialController::class, 'home'])->name('commercial.home');
Route::get('/pricing', [CommercialController::class, 'pricing'])->name('commercial.pricing');
Route::get('/for/{industry}', [CommercialController::class, 'industry'])->name('commercial.industry');
Route::get('/info/{slug}', [CommercialController::class, 'page'])->name('commercial.page');

// Public guest portal — no auth; tenant resolved from host; feature-gated (WEB).
Route::get('/stay', [PublicPortalController::class, 'property'])->name('public.property');
Route::post('/stay/book', [PublicPortalController::class, 'book'])->name('public.booking.book');
Route::get('/booking/{confirmation}', [PublicPortalController::class, 'showBooking'])->name('public.booking.show');
Route::get('/m/{token}', [PublicPortalController::class, 'menu'])->name('public.menu');

// Public QR table ordering — no auth; tenant from host; table from QR token.
Route::get('/t/{token}', [QrOrderController::class, 'show'])->name('public.qr.show');
Route::post('/t/{token}/order', [QrOrderController::class, 'submit'])->middleware('throttle:30,1')->name('public.qr.submit');
Route::post('/t/{token}/waiter', [QrOrderController::class, 'requestWaiter'])->middleware('throttle:20,1')->name('public.qr.waiter');
Route::post('/t/{token}/bill', [QrOrderController::class, 'requestBill'])->middleware('throttle:20,1')->name('public.qr.bill');

// Public delivery order tracking by unguessable token (spec §38).
Route::get('/track/{token}', [DeliveryTrackingController::class, 'show'])->name('public.delivery.track');

// Tenant console — requires auth + active membership in the resolved tenant.
// In-app notification center (brief §28) — available to any signed-in user on
// any host (tenant context is resolved from the host when present).
Route::middleware(['auth'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id')->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.readAll');
    Route::post('/notifications/announce', [NotificationController::class, 'announce'])->name('notifications.announce');
});

Route::middleware(['auth', 'tenant.member'])->group(function () {
    Route::get('/translations', [TranslationController::class, 'index'])->name('translations.index');
    Route::post('/translations/draft', [TranslationController::class, 'startDraft'])->name('translations.draft');
    Route::post('/translations/draft/{version}/entry', [TranslationController::class, 'putEntry'])->name('translations.entry');
    Route::post('/translations/draft/{version}/publish', [TranslationController::class, 'publish'])->name('translations.publish');
    Route::post('/translations/rollback', [TranslationController::class, 'rollback'])->name('translations.rollback');

    // Restaurant POS (feature-gated on the 'pos' entitlement in the controller).
    Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('/pos/orders', [PosController::class, 'openOrder'])->name('pos.orders.open');
    Route::post('/pos/orders/{order}/items', [PosController::class, 'addItem'])->name('pos.orders.items');
    Route::post('/pos/orders/{order}/send', [PosController::class, 'send'])->name('pos.orders.send');
    Route::post('/pos/orders/{order}/send-course', [PosController::class, 'sendCourse'])->name('pos.orders.send-course');
    Route::post('/pos/orders/{order}/approve', [PosController::class, 'approveQr'])->name('pos.orders.approve');
    Route::post('/pos/orders/{order}/hold', [PosController::class, 'hold'])->name('pos.orders.hold');
    Route::post('/pos/orders/{order}/resume', [PosController::class, 'resume'])->name('pos.orders.resume');
    Route::post('/pos/orders/{order}/lines/{line}/amend', [PosController::class, 'amendLine'])->name('pos.orders.lines.amend');
    Route::post('/pos/orders/{order}/discount', [PosController::class, 'discount'])->name('pos.orders.discount');
    Route::post('/pos/orders/{order}/pay', [PosController::class, 'pay'])->name('pos.orders.pay');
    Route::post('/pos/orders/{order}/refund', [PosController::class, 'refund'])->name('pos.orders.refund');
    Route::get('/pos/receipts/{receipt}', [ReceiptController::class, 'show'])->name('pos.receipts.show');
    Route::post('/pos/receipts/{receipt}/reprint', [ReceiptController::class, 'reprint'])->name('pos.receipts.reprint');
    Route::post('/pos/shifts', [PosController::class, 'openShift'])->name('pos.shifts.open');
    Route::post('/pos/shifts/{shift}/close', [PosController::class, 'closeShift'])->name('pos.shifts.close');

    // Restaurant floor & table management (feature-gated on the 'pos' entitlement).
    Route::get('/floor', [FloorController::class, 'index'])->name('floor.index');
    Route::post('/floor/areas', [FloorController::class, 'storeArea'])->name('floor.areas.store');
    Route::post('/floor/tables', [FloorController::class, 'storeTable'])->name('floor.tables.store');
    Route::post('/floor/tables/{table}/status', [FloorController::class, 'setStatus'])->name('floor.tables.status');
    Route::post('/floor/tables/{table}/waiter', [FloorController::class, 'assignWaiter'])->name('floor.tables.waiter');
    Route::post('/floor/tables/{table}/combine', [FloorController::class, 'combine'])->name('floor.tables.combine');
    Route::post('/floor/tables/{table}/qr', [FloorController::class, 'rotateQr'])->name('floor.tables.qr');
    Route::post('/floor/tables/{table}/deactivate', [FloorController::class, 'deactivate'])->name('floor.tables.deactivate');
    Route::post('/floor/tables/{table}/activate', [FloorController::class, 'activate'])->name('floor.tables.activate');
    Route::post('/floor/orders/{order}/transfer', [FloorController::class, 'transfer'])->name('floor.orders.transfer');

    // Food cost & profitability report (feature-gated on recipe-costing / inventory).
    Route::get('/menu-cost', [MenuCostController::class, 'index'])->name('menu-cost.index');

    // Restaurant management reports (feature-gated on 'pos').
    Route::get('/restaurant-reports', [RestaurantReportController::class, 'index'])->name('restaurant-reports.index');
    Route::get('/restaurant-reports/export/products', [RestaurantReportController::class, 'exportProducts'])->name('restaurant-reports.export.products');

    // POS / edge device registry (cloud side of LAN-sync scaffolding, feature-gated on 'pos').
    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->name('devices.revoke');
    Route::post('/devices/{device}/lease', [DeviceController::class, 'lease'])->name('devices.lease');

    // Kitchen Display (feature-gated on the 'kds' entitlement in the controller).
    Route::get('/kds', [KdsController::class, 'board'])->name('kds.board');
    Route::post('/kds/tickets/{ticket}/advance', [KdsController::class, 'advance'])->name('kds.advance');

    // Hotel front desk (feature-gated on the 'pms' entitlement in the controller).
    Route::get('/front-desk', [FrontDeskController::class, 'index'])->name('frontdesk.index');
    Route::post('/front-desk/reservations', [FrontDeskController::class, 'book'])->name('frontdesk.book');
    Route::post('/front-desk/reservations/{reservation}/check-in', [FrontDeskController::class, 'checkIn'])->name('frontdesk.checkin');
    Route::post('/front-desk/reservations/{reservation}/pay', [FrontDeskController::class, 'pay'])->name('frontdesk.pay');
    Route::post('/front-desk/reservations/{reservation}/check-out', [FrontDeskController::class, 'checkOut'])->name('frontdesk.checkout');
    Route::post('/front-desk/night-audit', [FrontDeskController::class, 'nightAudit'])->name('frontdesk.nightaudit');

    // Inventory & stores (feature-gated on the 'inventory' entitlement in the controller).
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory/purchase-orders/{purchaseOrder}/receive', [InventoryController::class, 'receive'])->name('inventory.receive');
    Route::post('/inventory/counts', [InventoryController::class, 'openCount'])->name('inventory.counts.open');
    Route::post('/inventory/counts/{stockCount}/approve', [InventoryController::class, 'approveCount'])->name('inventory.counts.approve');

    // Finance & control (feature-gated on the 'finance' entitlement in the controller).
    Route::get('/finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('/finance/export/daily-revenue', [FinanceController::class, 'exportDailyRevenue'])->name('finance.export.daily');
    Route::post('/finance/periods/lock', [FinanceController::class, 'lockPeriod'])->name('finance.periods.lock');
    Route::post('/finance/periods/{period}/reopen', [FinanceController::class, 'reopenPeriod'])->name('finance.periods.reopen');
    Route::post('/finance/invoices', [FinanceController::class, 'enterInvoice'])->name('finance.invoices.enter');
    Route::post('/finance/invoices/{supplierInvoice}/pay', [FinanceController::class, 'payInvoice'])->name('finance.invoices.pay');

    // CRM, loyalty & events (feature-gated on 'loyalty' / 'events' in the controller).
    Route::get('/crm', [CrmController::class, 'index'])->name('crm.index');
    Route::post('/crm/customers', [CrmController::class, 'storeCustomer'])->name('crm.customers.store');
    Route::post('/crm/customers/merge', [CrmController::class, 'mergeCustomer'])->name('crm.customers.merge');
    Route::post('/crm/customers/{customer}/loyalty', [CrmController::class, 'adjustLoyalty'])->name('crm.loyalty.adjust');
    Route::post('/crm/feedback', [CrmController::class, 'storeFeedback'])->name('crm.feedback.store');
    Route::post('/crm/feedback/{feedback}/resolve', [CrmController::class, 'resolveFeedback'])->name('crm.feedback.resolve');
    Route::post('/crm/events', [CrmController::class, 'bookEvent'])->name('crm.events.book');
    Route::post('/crm/customers/{customer}/message', [CrmController::class, 'sendMessage'])->name('crm.messages.send');
    Route::post('/crm/events/{eventBooking}/deposit', [CrmController::class, 'payEventDeposit'])->name('crm.events.deposit');

    // HR & payroll (feature-gated on the 'hr' entitlement in the controller).
    Route::get('/hr', [HrController::class, 'index'])->name('hr.index');
    Route::post('/hr/employees', [HrController::class, 'storeEmployee'])->name('hr.employees.store');
    Route::post('/hr/employees/{employee}/shifts', [HrController::class, 'scheduleShift'])->name('hr.shifts.schedule');
    Route::post('/hr/payroll', [HrController::class, 'runPayroll'])->name('hr.payroll.run');

    // Workforce management (feature-gated on the 'workforce_management' entitlement).
    Route::get('/workforce', [WorkforceController::class, 'index'])->name('workforce.index');
    Route::post('/workforce/leave', [WorkforceController::class, 'requestLeave'])->name('workforce.leave.request');
    Route::post('/workforce/leave/{leaveRequest}/decide', [WorkforceController::class, 'decideLeave'])->name('workforce.leave.decide');

    // Engineering & maintenance (feature-gated on the 'maintenance' entitlement).
    Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
    Route::post('/maintenance/assets', [MaintenanceController::class, 'storeAsset'])->name('maintenance.assets.store');
    Route::post('/maintenance/work-orders', [MaintenanceController::class, 'storeOrder'])->name('maintenance.orders.store');
    Route::post('/maintenance/work-orders/{order}/assign', [MaintenanceController::class, 'assign'])->name('maintenance.orders.assign');
    Route::post('/maintenance/work-orders/{order}/transition', [MaintenanceController::class, 'transition'])->name('maintenance.orders.transition');
    Route::post('/maintenance/preventive/run', [MaintenanceController::class, 'runPreventive'])->name('maintenance.preventive.run');

    // Laundry & valet (feature-gated on the 'laundry' entitlement).
    Route::get('/laundry', [LaundryController::class, 'index'])->name('laundry.index');
    Route::post('/laundry/orders', [LaundryController::class, 'store'])->name('laundry.orders.store');
    Route::post('/laundry/orders/{order}/transition', [LaundryController::class, 'transition'])->name('laundry.orders.transition');

    // Minibar (feature-gated on the 'minibar' entitlement).
    Route::get('/minibar', [MinibarController::class, 'index'])->name('minibar.index');
    Route::post('/minibar/items', [MinibarController::class, 'storeItem'])->name('minibar.items.store');
    Route::post('/minibar/consumptions', [MinibarController::class, 'postConsumption'])->name('minibar.consumptions.post');
    Route::post('/minibar/consumptions/{consumption}', [MinibarController::class, 'updateConsumption'])->name('minibar.consumptions.update');

    // Concierge & guest requests (feature-gated on the 'concierge' entitlement).
    Route::get('/concierge', [ConciergeController::class, 'index'])->name('concierge.index');
    Route::post('/concierge/requests', [ConciergeController::class, 'store'])->name('concierge.requests.store');
    Route::post('/concierge/requests/{conciergeRequest}/assign', [ConciergeController::class, 'assign'])->name('concierge.requests.assign');
    Route::post('/concierge/requests/{conciergeRequest}/transition', [ConciergeController::class, 'transition'])->name('concierge.requests.transition');

    // Security & incident (feature-gated on the 'security_incident' entitlement).
    Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
    Route::post('/security/incidents', [SecurityController::class, 'store'])->name('security.incidents.store');
    Route::post('/security/incidents/{incident}/assign', [SecurityController::class, 'assign'])->name('security.incidents.assign');
    Route::post('/security/incidents/{incident}/transition', [SecurityController::class, 'transition'])->name('security.incidents.transition');

    // Food safety / HACCP (feature-gated on the 'food_safety' entitlement).
    Route::get('/food-safety', [FoodSafetyController::class, 'index'])->name('food-safety.index');
    Route::post('/food-safety/checks', [FoodSafetyController::class, 'store'])->name('food-safety.checks.store');

    // Quality & compliance (feature-gated on the 'quality_compliance' entitlement).
    Route::get('/compliance', [ComplianceController::class, 'index'])->name('compliance.index');
    Route::post('/compliance/audits', [ComplianceController::class, 'store'])->name('compliance.audits.store');
    Route::post('/compliance/audits/{audit}/transition', [ComplianceController::class, 'transition'])->name('compliance.audits.transition');

    // Sustainability (feature-gated on the 'sustainability' entitlement).
    Route::get('/sustainability', [SustainabilityController::class, 'index'])->name('sustainability.index');
    Route::post('/sustainability/readings', [SustainabilityController::class, 'store'])->name('sustainability.readings.store');

    // Accounts receivable (feature-gated on the 'accounts_receivable' entitlement).
    Route::get('/receivables', [ReceivablesController::class, 'index'])->name('receivables.index');
    Route::post('/receivables', [ReceivablesController::class, 'store'])->name('receivables.store');
    Route::post('/receivables/{invoice}/pay', [ReceivablesController::class, 'pay'])->name('receivables.pay');
    Route::post('/receivables/{invoice}/void', [ReceivablesController::class, 'void'])->name('receivables.void');

    // Cash & treasury (feature-gated on the 'cash_treasury' entitlement).
    Route::get('/treasury', [TreasuryController::class, 'index'])->name('treasury.index');
    Route::post('/treasury/accounts', [TreasuryController::class, 'storeAccount'])->name('treasury.accounts.store');
    Route::post('/treasury/accounts/{account}/transactions', [TreasuryController::class, 'storeTransaction'])->name('treasury.transactions.store');
    Route::post('/treasury/transfer', [TreasuryController::class, 'transfer'])->name('treasury.transfer');

    // Budget & cost control (feature-gated on the 'budget_cost_control' entitlement).
    Route::get('/budgets', [BudgetController::class, 'index'])->name('budgets.index');
    Route::post('/budgets', [BudgetController::class, 'store'])->name('budgets.store');
    Route::get('/budgets/{budget}', [BudgetController::class, 'show'])->name('budgets.show');
    Route::post('/budgets/{budget}/lines', [BudgetController::class, 'storeLine'])->name('budgets.lines.store');
    Route::patch('/budgets/{budget}/status', [BudgetController::class, 'updateStatus'])->name('budgets.status');

    // Fixed assets (feature-gated on the 'fixed_assets' entitlement).
    Route::get('/fixed-assets', [FixedAssetController::class, 'index'])->name('assets.index');
    Route::post('/fixed-assets', [FixedAssetController::class, 'store'])->name('assets.store');
    Route::post('/fixed-assets/{asset}/dispose', [FixedAssetController::class, 'dispose'])->name('assets.dispose');

    // Tax & fiscal (feature-gated on the 'tax_fiscal' entitlement).
    Route::get('/tax', [TaxController::class, 'index'])->name('tax.index');
    Route::post('/tax/rates', [TaxController::class, 'storeRate'])->name('tax.rates.store');
    Route::post('/tax/filings', [TaxController::class, 'storeFiling'])->name('tax.filings.store');
    Route::post('/tax/filings/{filing}/advance', [TaxController::class, 'advanceFiling'])->name('tax.filings.advance');

    // Table reservations (feature-gated on the 'table_reservation' entitlement).
    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::post('/reservations/{reservation}/transition', [ReservationController::class, 'transition'])->name('reservations.transition');

    // Room service (feature-gated on the 'room_service' entitlement).
    Route::get('/room-service', [RoomServiceController::class, 'index'])->name('room-service.index');
    Route::post('/room-service', [RoomServiceController::class, 'store'])->name('room-service.store');
    Route::post('/room-service/{order}/transition', [RoomServiceController::class, 'transition'])->name('room-service.transition');

    // Bar management (feature-gated on the 'bar_management' entitlement).
    Route::get('/bar', [BarController::class, 'index'])->name('bar.index');
    Route::post('/bar', [BarController::class, 'store'])->name('bar.store');
    Route::post('/bar/{tab}/items', [BarController::class, 'addItem'])->name('bar.items.add');
    Route::post('/bar/{tab}/action', [BarController::class, 'action'])->name('bar.action');

    // Food delivery & tracking (feature-gated on the 'food_delivery' entitlement).
    Route::get('/delivery', [DeliveryController::class, 'index'])->name('delivery.index');
    Route::post('/delivery', [DeliveryController::class, 'store'])->name('delivery.store');
    Route::post('/delivery/zones', [DeliveryController::class, 'storeZone'])->name('delivery.zones.store');
    Route::post('/delivery/riders', [DeliveryController::class, 'storeRider'])->name('delivery.riders.store');
    Route::post('/delivery/{order}/driver', [DeliveryController::class, 'assignDriver'])->name('delivery.driver');
    Route::post('/delivery/{order}/zone', [DeliveryController::class, 'applyZone'])->name('delivery.zone');
    Route::post('/delivery/{order}/rider', [DeliveryController::class, 'assignRider'])->name('delivery.rider');
    Route::post('/delivery/{order}/proof', [DeliveryController::class, 'recordProof'])->name('delivery.proof');
    Route::post('/delivery/{order}/cod', [DeliveryController::class, 'recordCod'])->name('delivery.cod');
    Route::post('/delivery/{order}/transition', [DeliveryController::class, 'transition'])->name('delivery.transition');

    // BI & analytics (feature-gated on the 'bi_analytics' entitlement, read-only).
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

    // Spa & wellness (feature-gated on the 'spa_wellness' entitlement).
    Route::get('/spa', [SpaController::class, 'index'])->name('spa.index');
    Route::post('/spa/treatments', [SpaController::class, 'storeTreatment'])->name('spa.treatments.store');
    Route::post('/spa/appointments', [SpaController::class, 'storeAppointment'])->name('spa.appointments.store');
    Route::post('/spa/appointments/{appointment}/transition', [SpaController::class, 'transition'])->name('spa.appointments.transition');

    // Gym & recreation (feature-gated on the 'gym_recreation' entitlement).
    Route::get('/recreation', [RecreationController::class, 'index'])->name('recreation.index');
    Route::post('/recreation/classes', [RecreationController::class, 'storeClass'])->name('recreation.classes.store');
    Route::post('/recreation/classes/{gymClass}/book', [RecreationController::class, 'book'])->name('recreation.book');
    Route::post('/recreation/bookings/{booking}/status', [RecreationController::class, 'bookingStatus'])->name('recreation.bookings.status');

    // VIP guests (feature-gated on the 'vip_guest' entitlement).
    Route::get('/vip', [VipController::class, 'index'])->name('vip.index');
    Route::post('/vip', [VipController::class, 'store'])->name('vip.store');
    Route::post('/vip/{vipGuest}/tier', [VipController::class, 'setTier'])->name('vip.tier');
    Route::post('/vip/{vipGuest}/notes', [VipController::class, 'addNote'])->name('vip.notes.add');

    // Transportation & fleet (feature-gated on the 'transportation_fleet' entitlement).
    Route::get('/fleet', [FleetController::class, 'index'])->name('fleet.index');
    Route::post('/fleet/vehicles', [FleetController::class, 'storeVehicle'])->name('fleet.vehicles.store');
    Route::post('/fleet/vehicles/{vehicle}/status', [FleetController::class, 'vehicleStatus'])->name('fleet.vehicles.status');
    Route::post('/fleet/trips', [FleetController::class, 'bookTrip'])->name('fleet.trips.store');
    Route::post('/fleet/trips/{trip}/transition', [FleetController::class, 'transitionTrip'])->name('fleet.trips.transition');

    // Tenant self-service subscription & billing (permission-gated, BIL).
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
    Route::get('/billing/return/{txRef}', [BillingController::class, 'return'])->name('billing.return');

    // Tenant support centre (spec §29).
    Route::get('/support', [SupportController::class, 'index'])->name('support.index');
    Route::post('/support', [SupportController::class, 'store'])->name('support.store');
    Route::get('/support/{ticket}', [SupportController::class, 'show'])->whereNumber('ticket')->name('support.show');
    Route::post('/support/{ticket}/reply', [SupportController::class, 'reply'])->whereNumber('ticket')->name('support.reply');
    Route::post('/support/{ticket}/rate', [SupportController::class, 'rate'])->whereNumber('ticket')->name('support.rate');

    // Tenant add-on lifecycle: buy / change qty / renew / cancel (spec §21).
    Route::get('/addons', [TenantAddonController::class, 'index'])->name('addons.index');
    Route::post('/addons/purchase', [TenantAddonController::class, 'purchase'])->name('addons.purchase');
    Route::post('/addons/{tenantAddon}/quantity', [TenantAddonController::class, 'changeQuantity'])->whereNumber('tenantAddon')->name('addons.quantity');
    Route::post('/addons/{tenantAddon}/renew', [TenantAddonController::class, 'renew'])->whereNumber('tenantAddon')->name('addons.renew');
    Route::post('/addons/{tenantAddon}/cancel', [TenantAddonController::class, 'cancel'])->whereNumber('tenantAddon')->name('addons.cancel');

    // Tenant admin dashboard (brief §17): live overview for the acting tenant.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('tenant.dashboard');

    // Tenant onboarding wizard (brief §16): guided, resumable first-run checklist.
    Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::post('/onboarding/step', [OnboardingController::class, 'step'])->name('onboarding.step');
    Route::post('/onboarding/dismiss', [OnboardingController::class, 'dismiss'])->name('onboarding.dismiss');

    // Tenant business profile (brief §18): business identity + localisation.
    Route::get('/business-profile', [BusinessProfileController::class, 'edit'])->name('business-profile.edit');
    Route::put('/business-profile', [BusinessProfileController::class, 'update'])->name('business-profile.update');

    // Tenant module control center (brief §21): read-only view of entitlements.
    Route::get('/modules', [ModuleController::class, 'index'])->name('modules.index');

    // Tenant roles & permissions console (brief §20): custom roles from the
    // tenant-grantable permission catalogue. System roles are read-only.
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');

    // Tenant staff & memberships (brief §19): invite, assign roles, enable/disable.
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
    Route::put('/staff/{membership}', [StaffController::class, 'update'])->whereNumber('membership')->name('staff.update');
    Route::post('/staff/{membership}/deactivate', [StaffController::class, 'deactivate'])->whereNumber('membership')->name('staff.deactivate');
    Route::post('/staff/{membership}/activate', [StaffController::class, 'activate'])->whereNumber('membership')->name('staff.activate');
    Route::post('/staff/{membership}/reset-password', [StaffController::class, 'resetPassword'])->whereNumber('membership')->name('staff.reset');

    // Business configuration structure (brief §18): properties, buildings,
    // floors, outlets, stations and departments. View vs manage split in-controller.
    Route::get('/structure', [BusinessConfigController::class, 'index'])->name('structure.index');
    Route::post('/structure/{type}', [BusinessConfigController::class, 'store'])->name('structure.store');
    Route::put('/structure/{type}/{id}', [BusinessConfigController::class, 'update'])->whereNumber('id')->name('structure.update');
    Route::delete('/structure/{type}/{id}', [BusinessConfigController::class, 'destroy'])->whereNumber('id')->name('structure.destroy');

    // Tenant theme & branding (permission-gated, versioned via config engine).
    Route::get('/branding', [BrandingController::class, 'index'])->name('branding.index');
    Route::post('/branding', [BrandingController::class, 'save'])->name('branding.save');
    Route::post('/branding/publish', [BrandingController::class, 'publish'])->name('branding.publish');

    // Tenant custom domains (permission-gated; request + track status).
    Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
    Route::post('/domains', [DomainController::class, 'request'])->name('domains.request');

    // Public-site content (permission-gated).
    Route::get('/cms', [CmsController::class, 'index'])->name('cms.index');
    Route::post('/cms', [CmsController::class, 'save'])->name('cms.save');
    Route::post('/cms/{cmsPage}/publish', [CmsController::class, 'publish'])->name('cms.publish');
    Route::post('/cms/{cmsPage}/unpublish', [CmsController::class, 'unpublish'])->name('cms.unpublish');

    // Tenant website builder (brief §23): section-based public pages.
    Route::get('/website', [WebsiteBuilderController::class, 'index'])->name('website.index');
    Route::post('/website', [WebsiteBuilderController::class, 'store'])->name('website.store');
    Route::get('/website/{page}', [WebsiteBuilderController::class, 'show'])->whereNumber('page')->name('website.show');
    Route::post('/website/{page}/sections', [WebsiteBuilderController::class, 'addSection'])->whereNumber('page')->name('website.sections.add');
    Route::post('/website/{page}/sections/move', [WebsiteBuilderController::class, 'moveSection'])->whereNumber('page')->name('website.sections.move');
    Route::post('/website/{page}/sections/remove', [WebsiteBuilderController::class, 'removeSection'])->whereNumber('page')->name('website.sections.remove');
    Route::post('/website/{page}/publish', [WebsiteBuilderController::class, 'publish'])->whereNumber('page')->name('website.publish');
    Route::post('/website/{page}/unpublish', [WebsiteBuilderController::class, 'unpublish'])->whereNumber('page')->name('website.unpublish');
    Route::post('/website/{page}/rollback', [WebsiteBuilderController::class, 'rollback'])->whereNumber('page')->name('website.rollback');
    Route::post('/website/{page}/duplicate', [WebsiteBuilderController::class, 'duplicate'])->whereNumber('page')->name('website.duplicate');
    Route::post('/website/{page}/archive', [WebsiteBuilderController::class, 'archive'])->whereNumber('page')->name('website.archive');
});

// Platform console — platform staff only (separate guard/boundary).
Route::middleware(['auth'])->prefix('platform')->group(function () {
    // Control-plane dashboard — live DB metrics (brief §6).
    Route::get('/', [PlatformDashboardController::class, 'index'])->name('platform.dashboard');

    // Audit log viewer — append-only, read-only (brief §29).
    Route::get('/audit', [PlatformAuditController::class, 'index'])->name('platform.audit');

    // Subscription administration (brief §11, §34 Billing → Subscriptions).
    Route::get('/subscriptions', [PlatformSubscriptionController::class, 'index'])->name('platform.subscriptions');
    Route::get('/subscriptions/{subscription}', [PlatformSubscriptionController::class, 'show'])->whereNumber('subscription')->name('platform.subscriptions.show');
    Route::post('/subscriptions/{subscription}/plan', [PlatformSubscriptionController::class, 'changePlan'])->whereNumber('subscription')->name('platform.subscriptions.plan');
    Route::post('/subscriptions/{subscription}/grace', [PlatformSubscriptionController::class, 'extendGrace'])->whereNumber('subscription')->name('platform.subscriptions.grace');
    Route::post('/subscriptions/{subscription}/state', [PlatformSubscriptionController::class, 'transition'])->whereNumber('subscription')->name('platform.subscriptions.state');
    Route::post('/subscriptions/{subscription}/invoice', [PlatformSubscriptionController::class, 'invoice'])->whereNumber('subscription')->name('platform.subscriptions.invoice');

    // Tenant lifecycle: full CRUD + onboarding + subscription assignment (PLT-01).
    Route::get('/tenants', [PlatformTenantController::class, 'index'])->name('platform.tenants');
    Route::get('/tenants/create', [PlatformTenantController::class, 'create'])->name('platform.tenants.create');
    Route::post('/tenants', [PlatformTenantController::class, 'store'])->name('platform.tenants.store');
    Route::get('/tenants/{tenant}', [PlatformTenantController::class, 'show'])->name('platform.tenants.show');
    Route::get('/tenants/{tenant}/edit', [PlatformTenantController::class, 'edit'])->name('platform.tenants.edit');
    Route::put('/tenants/{tenant}', [PlatformTenantController::class, 'update'])->name('platform.tenants.update');
    Route::post('/tenants/{tenant}/suspend', [PlatformTenantController::class, 'suspend'])->name('platform.tenants.suspend');
    Route::post('/tenants/{tenant}/activate', [PlatformTenantController::class, 'activate'])->name('platform.tenants.activate');
    Route::post('/tenants/{tenant}/subscription', [PlatformTenantController::class, 'assignPlan'])->name('platform.tenants.subscription');
    Route::delete('/tenants/{tenant}', [PlatformTenantController::class, 'destroy'])->name('platform.tenants.destroy');

    // Guided, idempotent tenant provisioning (brief §12, §34 Tenants → Provisioning).
    Route::get('/provisioning', [PlatformProvisioningController::class, 'index'])->name('platform.provisioning');
    Route::get('/provisioning/create', [PlatformProvisioningController::class, 'create'])->name('platform.provisioning.create');
    Route::post('/provisioning', [PlatformProvisioningController::class, 'store'])->name('platform.provisioning.store');
    Route::post('/provisioning/{provisioning}/retry', [PlatformProvisioningController::class, 'retry'])->name('platform.provisioning.retry');

    // Plans & pricing catalogue (read + version lifecycle).
    Route::get('/plans', [PlatformPlanController::class, 'index'])->name('platform.plans');

    // Central ERP Module Registry (brief §8, §34 Products → Module Registry).
    Route::get('/modules', [PlatformModuleController::class, 'index'])->name('platform.modules');
    Route::get('/modules/create', [PlatformModuleController::class, 'create'])->name('platform.modules.create');
    Route::post('/modules', [PlatformModuleController::class, 'store'])->name('platform.modules.store');
    Route::get('/modules/{module}/edit', [PlatformModuleController::class, 'edit'])->name('platform.modules.edit');
    Route::put('/modules/{module}', [PlatformModuleController::class, 'update'])->name('platform.modules.update');

    // No-code subscription package builder (brief §9, §34 Products → Packages).
    Route::get('/packages', [PlatformPackageController::class, 'index'])->name('platform.packages');
    Route::get('/packages/create', [PlatformPackageController::class, 'create'])->name('platform.packages.create');
    Route::post('/packages', [PlatformPackageController::class, 'store'])->name('platform.packages.store');
    Route::get('/packages/{plan}', [PlatformPackageController::class, 'show'])->name('platform.packages.show');
    Route::get('/packages/{plan}/versions/{version}/edit', [PlatformPackageController::class, 'editVersion'])->name('platform.packages.version.edit');
    Route::put('/packages/{plan}/versions/{version}', [PlatformPackageController::class, 'updateVersion'])->name('platform.packages.version.update');
    Route::post('/packages/{plan}/versions/{version}/publish', [PlatformPackageController::class, 'publishVersion'])->name('platform.packages.version.publish');
    Route::post('/packages/{plan}/new-version', [PlatformPackageController::class, 'newVersion'])->name('platform.packages.new-version');
    Route::post('/packages/{plan}/duplicate', [PlatformPackageController::class, 'duplicate'])->name('platform.packages.duplicate');
    Route::post('/packages/{plan}/activate', [PlatformPackageController::class, 'activate'])->name('platform.packages.activate');
    Route::post('/packages/{plan}/deactivate', [PlatformPackageController::class, 'deactivate'])->name('platform.packages.deactivate');

    // Add-on catalogue (brief §10, §34 Products → Add-ons).
    Route::get('/addons', [PlatformAddonController::class, 'index'])->name('platform.addons');
    Route::get('/addons/create', [PlatformAddonController::class, 'create'])->name('platform.addons.create');
    Route::post('/addons', [PlatformAddonController::class, 'store'])->name('platform.addons.store');
    Route::get('/addons/{addon}/edit', [PlatformAddonController::class, 'edit'])->name('platform.addons.edit');
    Route::put('/addons/{addon}', [PlatformAddonController::class, 'update'])->name('platform.addons.update');
    Route::post('/addons/{addon}/activate', [PlatformAddonController::class, 'activate'])->name('platform.addons.activate');
    Route::post('/addons/{addon}/deactivate', [PlatformAddonController::class, 'deactivate'])->name('platform.addons.deactivate');

    // Platform health & metrics overview.
    Route::get('/health', [PlatformHealthController::class, 'index'])->name('platform.health');

    // Platform billing dashboard (§30) + financial reports/exports (§32).
    Route::get('/billing-dashboard', [PlatformBillingDashboardController::class, 'index'])->name('platform.billing.dashboard');
    Route::get('/billing-dashboard/export/{report}', [PlatformBillingDashboardController::class, 'export'])->name('platform.billing.export');

    // Platform support desk — cross-tenant ticket triage (spec §29).
    Route::get('/support', [PlatformSupportController::class, 'index'])->name('platform.support');
    Route::get('/support/{ticket}', [PlatformSupportController::class, 'show'])->whereNumber('ticket')->name('platform.support.show');
    Route::post('/support/{ticket}/reply', [PlatformSupportController::class, 'reply'])->whereNumber('ticket')->name('platform.support.reply');
    Route::post('/support/{ticket}/assign', [PlatformSupportController::class, 'assign'])->whereNumber('ticket')->name('platform.support.assign');
    Route::post('/support/{ticket}/resolve', [PlatformSupportController::class, 'resolve'])->whereNumber('ticket')->name('platform.support.resolve');
    Route::post('/support/{ticket}/close', [PlatformSupportController::class, 'close'])->whereNumber('ticket')->name('platform.support.close');

    // Betanor sales CRM: leads → opportunities → quotations/contracts → tenant (§27, §28).
    Route::get('/sales', [PlatformSalesController::class, 'index'])->name('platform.sales');
    Route::post('/sales/leads', [PlatformSalesController::class, 'storeLead'])->name('platform.sales.leads.store');
    Route::post('/sales/leads/{lead}/qualify', [PlatformSalesController::class, 'qualifyLead'])->whereNumber('lead')->name('platform.sales.leads.qualify');
    Route::post('/sales/leads/{lead}/opportunity', [PlatformSalesController::class, 'openOpportunity'])->whereNumber('lead')->name('platform.sales.leads.opportunity');
    Route::get('/sales/opportunities/{opportunity}', [PlatformSalesController::class, 'show'])->whereNumber('opportunity')->name('platform.sales.opportunity');
    Route::post('/sales/opportunities/{opportunity}/advance', [PlatformSalesController::class, 'advance'])->whereNumber('opportunity')->name('platform.sales.advance');
    Route::post('/sales/opportunities/{opportunity}/quotations', [PlatformSalesController::class, 'storeQuotation'])->whereNumber('opportunity')->name('platform.sales.quotations.store');
    Route::post('/sales/quotations/{quotation}/send', [PlatformSalesController::class, 'sendQuotation'])->whereNumber('quotation')->name('platform.sales.quotations.send');
    Route::post('/sales/quotations/{quotation}/decide', [PlatformSalesController::class, 'decideQuotation'])->whereNumber('quotation')->name('platform.sales.quotations.decide');
    Route::post('/sales/opportunities/{opportunity}/convert', [PlatformSalesController::class, 'convert'])->whereNumber('opportunity')->name('platform.sales.convert');

    // Chapa payment-integration administration (spec §13).
    Route::get('/integrations/chapa', [PlatformChapaController::class, 'index'])->name('platform.integrations.chapa');
    Route::post('/integrations/chapa/test', [PlatformChapaController::class, 'test'])->name('platform.integrations.chapa.test');
    Route::post('/integrations/chapa/retry', [PlatformChapaController::class, 'retry'])->name('platform.integrations.chapa.retry');

    // Control-plane branding policy per tenant (allowed presets + override).
    Route::get('/tenants/{tenant}/branding', [PlatformBrandingController::class, 'edit'])->name('platform.branding.edit');
    Route::post('/tenants/{tenant}/branding', [PlatformBrandingController::class, 'update'])->name('platform.branding.update');

    // Platform staff management (brief §14, §34 Administration → Platform Users).
    Route::get('/users', [PlatformUserController::class, 'index'])->name('platform.users');
    Route::get('/users/create', [PlatformUserController::class, 'create'])->name('platform.users.create');
    Route::post('/users', [PlatformUserController::class, 'store'])->name('platform.users.store');
    Route::get('/users/{user}/edit', [PlatformUserController::class, 'edit'])->name('platform.users.edit');
    Route::put('/users/{user}', [PlatformUserController::class, 'update'])->name('platform.users.update');
    Route::post('/users/{user}/deactivate', [PlatformUserController::class, 'deactivate'])->name('platform.users.deactivate');
    Route::post('/users/{user}/activate', [PlatformUserController::class, 'activate'])->name('platform.users.activate');
    Route::post('/users/{user}/reset-password', [PlatformUserController::class, 'resetPassword'])->name('platform.users.reset');

    // Platform marketing CMS (brief §15, §34 Platform CMS).
    Route::get('/cms', [PlatformCmsController::class, 'index'])->name('platform.cms');
    Route::post('/cms', [PlatformCmsController::class, 'save'])->name('platform.cms.save');
    Route::post('/cms/{page}/publish', [PlatformCmsController::class, 'publish'])->whereNumber('page')->name('platform.cms.publish');
    Route::post('/cms/{page}/unpublish', [PlatformCmsController::class, 'unpublish'])->whereNumber('page')->name('platform.cms.unpublish');
    Route::post('/cms/{page}/rollback', [PlatformCmsController::class, 'rollback'])->whereNumber('page')->name('platform.cms.rollback');

    // Platform reference catalogues / master data (brief §27, §34 Administration).
    Route::get('/master-data', [PlatformMasterDataController::class, 'index'])->name('platform.masterdata');
    Route::post('/master-data/{catalog}', [PlatformMasterDataController::class, 'store'])->name('platform.masterdata.store');
    Route::put('/master-data/item/{item}', [PlatformMasterDataController::class, 'update'])->whereNumber('item')->name('platform.masterdata.update');
    Route::delete('/master-data/item/{item}', [PlatformMasterDataController::class, 'destroy'])->whereNumber('item')->name('platform.masterdata.destroy');

    // Control-plane custom-domain lifecycle across tenants.
    Route::get('/domains', [PlatformDomainController::class, 'index'])->name('platform.domains');
    Route::post('/domains/{domain}/transition', [PlatformDomainController::class, 'transition'])->name('platform.domains.transition');
});

// Local-only Chapa SIMULATOR screens (never real money; disabled in production).
if (! app()->environment('production')) {
    Route::get('/_sim/chapa/checkout', [SimulatorController::class, 'checkout'])->name('sim.chapa.checkout');
    Route::post('/_sim/chapa/pay', [SimulatorController::class, 'pay'])->name('sim.chapa.pay');

    // Design-system showcase / living component reference (DS-39). Dev only.
    Route::view('/_design-system', 'dev.design-system')->name('dev.design-system');
}

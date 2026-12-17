<?php

use App\Http\Controllers\API\Administration\AuditTrailController;
use App\Http\Controllers\API\Administration\PermissionController;
use App\Http\Controllers\API\Administration\RoleController;
use App\Http\Controllers\API\Administration\SessionSettingController;
use App\Http\Controllers\API\Administration\UserController;
use App\Http\Controllers\API\Approvals\ApprovalController;
use App\Http\Controllers\API\Approvals\ApprovalFlowController;
use App\Http\Controllers\API\AttachmentController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\Categories\CategoryController;
use App\Http\Controllers\API\Customers\CustomerController;
use App\Http\Controllers\API\Erp\ErpController;
use App\Http\Controllers\API\Inventory\InventoryController;
use App\Http\Controllers\API\Inventory\StockCountController;
use App\Http\Controllers\API\Locations\LocationController;
use App\Http\Controllers\API\ModifierGroups\ModifierGroupController;
use App\Http\Controllers\API\NotificationController;
use App\Http\Controllers\API\PasswordResetController;
use App\Http\Controllers\API\Products\ProductController;
use App\Http\Controllers\API\Purchasing\PurchaseOrderController;
use App\Http\Controllers\API\Register\HeldSaleController;
use App\Http\Controllers\API\Register\RegisterCatalogController;
use App\Http\Controllers\API\Reports\ReportController;
use App\Http\Controllers\API\Sales\SaleController;
use App\Http\Controllers\API\Settings\StoreSettingController;
use App\Http\Controllers\API\Shifts\ShiftController;
use App\Http\Controllers\API\Storefront\StorefrontController;
use App\Http\Controllers\API\Suppliers\SupplierController;
use App\Http\Controllers\API\Terminals\TerminalController;
use Illuminate\Support\Facades\Route;

/*
| Every route but login: auth:sanctum + session.activity (Session Settings:
| idle time / session duration) + password.change (outside /auth) + the spatie `permission:` middleware
| of its <module>-<action> (`a|b` = either). The Administrator passes every
| check (Gate::before, AppServiceProvider). REST verbs; route names
| <module>.<action>. A new module: its routes here, its permissions in a
| seeder listed in PermissionSeeder::MODULES.
*/

// ── Public: the store's own website (no sign-in; customer-facing fields only) ──
Route::get('/storefront', StorefrontController::class)->middleware('throttle:storefront')->name('storefront');

Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
    Route::post('/login', 'login')->middleware('throttle:login')->name('login');
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-reset')->name('forgot-password');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset')->name('reset-password');

    Route::middleware(['auth:sanctum', 'session.activity'])->group(function () {
        Route::get('/init', 'init')->name('init');
        // the SPA's activity heartbeat / idle confirmation (passive)
        Route::get('/ping', 'ping')->name('ping');
        Route::post('/logout', 'logout')->name('logout');
        Route::put('/profile', 'updateProfile')->name('profile');
    });
});

Route::middleware(['auth:sanctum', 'session.activity', 'password.change'])->group(function () {

    // ── Notifications (the signed-in user's own) ─────────────────────
    Route::prefix('notifications')->name('notifications.')->controller(NotificationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/unread-count', 'unreadCount')->name('unread-count');
        Route::post('/read-all', 'markAllRead')->name('read-all');
        Route::post('/{id}/read', 'markRead')->name('read');
        Route::delete('/{id}', 'destroy')->name('destroy');
    });

    // ── Attachments (any App\Support\RecordTypes record: <type>-list to see, <type>-edit to change) ──
    Route::prefix('attachments')->name('attachments.')->controller(AttachmentController::class)->group(function () {
        Route::get('/{attachment}/download', 'download')->whereNumber('attachment')->name('download');
        Route::delete('/{attachment}', 'destroy')->whereNumber('attachment')->name('destroy');
        Route::get('/{type}/{id}', 'index')->whereNumber('id')->name('index');
        Route::post('/{type}/{id}', 'store')->whereNumber('id')->name('store');
    });

    // ── Approvals (everyone: what waits for them / what they requested; approval-list: all) ──
    Route::prefix('approvals')->name('approvals.')->controller(ApprovalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/submit', 'submit')->name('submit');
        Route::get('/record/{type}/{id}', 'forRecord')->whereNumber('id')->name('record');
        Route::get('/{approvalRequest}', 'show')->name('show');
        Route::post('/{approvalRequest}/approve', 'approve')->name('approve');
        Route::post('/{approvalRequest}/reject', 'reject')->name('reject');
        Route::post('/{approvalRequest}/cancel', 'cancel')->name('cancel');
    });

    Route::prefix('approval-flows')->name('approval-flows.')->controller(ApprovalFlowController::class)->middleware('permission:approval-flow-edit')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/options', 'options')->name('options');
        Route::post('/', 'store')->name('store');
        Route::put('/{approvalFlow}', 'update')->name('update');
        Route::delete('/{approvalFlow}', 'destroy')->name('destroy');
    });

    // ── Administration ───────────────────────────────────────────────
    Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:user-list')->name('index');
        Route::get('/form-options', 'formOptions')->middleware('permission:user-create|user-edit')->name('form-options');
        Route::get('/export', 'export')->middleware('permission:user-list')->name('export');
        Route::post('/', 'store')->middleware('permission:user-create')->name('store');
        Route::get('/{user}', 'show')->middleware('permission:user-list|user-edit')->name('show');
        Route::put('/{user}', 'update')->middleware('permission:user-edit')->name('update');
        Route::delete('/{user}/pos-pin', 'clearPosPin')->middleware('permission:user-edit')->name('pos-pin.clear');
        Route::delete('/{user}', 'destroy')->middleware('permission:user-delete')->name('destroy');
    });

    Route::prefix('roles')->name('roles.')->controller(RoleController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:role-list')->name('index');
        Route::get('/form-options', 'formOptions')->middleware('permission:role-create|role-edit')->name('form-options');
        Route::post('/', 'store')->middleware('permission:role-create')->name('store');
        Route::get('/{role}', 'show')->middleware('permission:role-list|role-edit')->name('show');
        Route::put('/{role}', 'update')->middleware('permission:role-edit')->name('update');
        // assign the role to many users at once
        Route::get('/{role}/users', 'users')->middleware('permission:role-edit')->name('users');
        Route::put('/{role}/users', 'assignUsers')->middleware('permission:role-edit')->name('users.assign');
        Route::delete('/{role}', 'destroy')->middleware('permission:role-delete')->name('destroy');
    });

    Route::prefix('permissions')->name('permissions.')->controller(PermissionController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:permission-list')->name('index');
        // give one permission to many roles at once (it edits those roles: role-edit)
        Route::get('/role-options', 'roleOptions')->middleware('permission:role-edit')->name('role-options');
        Route::put('/{permission}/roles', 'assignRoles')->middleware('permission:role-edit')->name('roles.assign');
    });

    Route::get('/session-settings', [SessionSettingController::class, 'show'])->middleware('permission:session-setting-edit')->name('session-settings.show');
    Route::put('/session-settings', [SessionSettingController::class, 'update'])->middleware('permission:session-setting-edit')->name('session-settings.update');

    Route::prefix('audit-trail')->name('audit-trail.')->controller(AuditTrailController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:audit-trail-list')->name('index');
        Route::get('/options', 'options')->middleware('permission:audit-trail-list')->name('options');
    });

    // ── Locations (make:module) ─────────────────────────────────────
    Route::prefix('locations')->name('locations.')->controller(LocationController::class)->group(function () {
        // stock pages and the register pick locations too
        Route::get('/', 'index')->middleware('permission:location-list|inventory-list|register-use')->name('index');
        Route::post('/', 'store')->middleware('permission:location-create')->name('store');
        Route::get('/{location}', 'show')->middleware('permission:location-list|location-edit')->name('show');
        Route::put('/{location}', 'update')->middleware('permission:location-edit')->name('update');
        Route::delete('/{location}', 'destroy')->middleware('permission:location-delete')->name('destroy');
    });

    // ── Categories (make:module) ─────────────────────────────────────
    Route::prefix('categories')->name('categories.')->controller(CategoryController::class)->group(function () {
        // the product form and filters pick categories too
        Route::get('/', 'index')->middleware('permission:category-list|product-list')->name('index');
        Route::post('/', 'store')->middleware('permission:category-create')->name('store');
        Route::get('/{category}', 'show')->middleware('permission:category-list|category-edit')->name('show');
        Route::put('/{category}', 'update')->middleware('permission:category-edit')->name('update');
        Route::delete('/{category}', 'destroy')->middleware('permission:category-delete')->name('destroy');
    });

    // ── Products (make:module) ─────────────────────────────────────
    Route::prefix('products')->name('products.')->controller(ProductController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:product-list')->name('index');
        Route::post('/', 'store')->middleware('permission:product-create')->name('store');
        Route::get('/{product}', 'show')->middleware('permission:product-list|product-edit')->name('show');
        Route::put('/{product}', 'update')->middleware('permission:product-edit')->name('update');
        Route::delete('/{product}', 'destroy')->middleware('permission:product-delete')->name('destroy');
    });

    // ── Inventory ───────────────────────────────────────────────
    Route::prefix('inventory')->name('inventory.')->controller(InventoryController::class)->group(function () {
        Route::get('/stock', 'stock')->middleware('permission:inventory-list')->name('stock');
        Route::get('/low-stock', 'lowStock')->middleware('permission:inventory-list')->name('low-stock');
        Route::get('/products/{product}/levels', 'levels')->middleware('permission:inventory-list|product-list')->name('levels');
        Route::get('/movements', 'movements')->middleware('permission:inventory-list')->name('movements');
        Route::get('/lots', 'lots')->middleware('permission:inventory-list|inventory-adjust|inventory-transfer')->name('lots');
        // the register picks serials in stock at its store; sales look up a serial's history
        Route::get('/serials', 'serials')->middleware('permission:inventory-list|register-use|sale-list')->name('serials');
        Route::get('/documents', 'documents')->middleware('permission:inventory-list')->name('documents');
        Route::get('/documents/{document}', 'document')->middleware('permission:inventory-list')->name('document');
        Route::post('/receipts', 'receive')->middleware('permission:inventory-receive')->name('receive');
        Route::post('/adjustments', 'adjust')->middleware('permission:inventory-adjust')->name('adjust');
        Route::post('/transfers', 'transfer')->middleware('permission:inventory-transfer')->name('transfer');
    });

    Route::prefix('inventory/counts')->name('inventory.counts.')->controller(StockCountController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:inventory-list')->name('index');
        Route::post('/', 'store')->middleware('permission:inventory-count')->name('store');
        Route::get('/{count}', 'show')->middleware('permission:inventory-list')->name('show');
        Route::put('/{count}', 'update')->middleware('permission:inventory-count')->name('update');
        Route::post('/{count}/post', 'post')->middleware('permission:inventory-count')->name('post');
        Route::post('/{count}/cancel', 'cancel')->middleware('permission:inventory-count')->name('cancel');
    });

    // ── Register (the sell screen's data) ───────────────────────
    Route::get('/register/catalog', RegisterCatalogController::class)->middleware('permission:register-use')->name('register.catalog');
    Route::get('/register/products', [RegisterCatalogController::class, 'products'])->middleware('permission:register-use')->name('register.products');

    // ── Terminals (registers) ───────────────────────────────────
    Route::prefix('terminals')->name('terminals.')->controller(TerminalController::class)->group(function () {
        // the shift and sales filters pick terminals too
        Route::get('/', 'index')->middleware('permission:terminal-list|shift-list|sale-list|report-view')->name('index');
        Route::post('/', 'store')->middleware('permission:terminal-create')->name('store');
        Route::get('/{terminal}', 'show')->middleware('permission:terminal-list|terminal-edit')->name('show');
        Route::put('/{terminal}', 'update')->middleware('permission:terminal-edit')->name('update');
        Route::delete('/{terminal}', 'destroy')->middleware('permission:terminal-delete')->name('destroy');
    });

    // ── Customers ───────────────────────────────────────────────
    Route::prefix('customers')->name('customers.')->controller(CustomerController::class)->group(function () {
        // the register looks customers up (and may add one when the cashier has customer-create)
        Route::get('/', 'index')->middleware('permission:customer-list|register-use')->name('index');
        Route::post('/', 'store')->middleware('permission:customer-create')->name('store');
        Route::get('/{customer}', 'show')->middleware('permission:customer-list|customer-edit')->name('show');
        Route::put('/{customer}', 'update')->middleware('permission:customer-edit')->name('update');
        Route::delete('/{customer}', 'destroy')->middleware('permission:customer-delete')->name('destroy');
    });

    // ── Suppliers ───────────────────────────────────────────────
    Route::prefix('suppliers')->name('suppliers.')->controller(SupplierController::class)->group(function () {
        // purchase orders and receipts pick suppliers too
        Route::get('/', 'index')->middleware('permission:supplier-list|purchase-order-list|inventory-receive')->name('index');
        Route::post('/', 'store')->middleware('permission:supplier-create')->name('store');
        Route::get('/{supplier}', 'show')->middleware('permission:supplier-list|supplier-edit')->name('show');
        Route::put('/{supplier}', 'update')->middleware('permission:supplier-edit')->name('update');
        Route::delete('/{supplier}', 'destroy')->middleware('permission:supplier-delete')->name('destroy');
    });

    // ── Store settings (read: everyone signed in; the register and receipts need them) ──
    Route::get('/store-settings', [StoreSettingController::class, 'show'])->name('store-settings.show');
    Route::put('/store-settings', [StoreSettingController::class, 'update'])->middleware('permission:store-setting-edit')->name('store-settings.update');

    // ── ERP connection and sync (Administration → ERP Connection) ──
    Route::prefix('erp')->name('erp.')->controller(ErpController::class)->group(function () {
        Route::get('/connection', 'show')->middleware('permission:erp-connection-edit|erp-sync-list')->name('connection.show');
        Route::put('/connection', 'update')->middleware('permission:erp-connection-edit')->name('connection.update');
        Route::post('/connection/test', 'test')->middleware(['permission:erp-connection-edit', 'throttle:10,1'])->name('connection.test');
        Route::get('/uploads', 'uploads')->middleware('permission:erp-sync-list')->name('uploads.index');
        Route::post('/uploads/send', 'send')->middleware(['permission:erp-sync-run', 'throttle:10,1'])->name('uploads.send');
        Route::post('/uploads/{upload}/retry', 'retry')->middleware(['permission:erp-sync-run', 'throttle:20,1'])->name('uploads.retry');
        Route::get('/pulls', 'pulls')->middleware('permission:erp-sync-list')->name('pulls.index');
        Route::post('/pulls', 'pull')->middleware(['permission:erp-sync-run', 'throttle:5,1'])->name('pulls.store');
    });

    // ── Shifts (cash drawer sessions) ───────────────────────────
    Route::prefix('shifts')->name('shifts.')->controller(ShiftController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:shift-list')->name('index');
        Route::get('/current', 'current')->middleware('permission:shift-use|shift-list')->name('current');
        Route::post('/', 'store')->middleware('permission:shift-use')->name('store');
        Route::get('/{shift}', 'show')->middleware('permission:shift-use|shift-list')->name('show');
        Route::post('/{shift}/cash', 'cash')->middleware('permission:shift-use')->name('cash');
        Route::post('/{shift}/close', 'close')->middleware('permission:shift-use')->name('close');
    });

    // ── Sales & returns ─────────────────────────────────────────
    Route::prefix('sales')->name('sales.')->controller(SaleController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:sale-list|sale-return')->name('index');
        Route::get('/lookup', 'lookup')->middleware('permission:sale-list|sale-return|register-use')->name('lookup');
        Route::post('/', 'store')->middleware('permission:register-use')->name('store');
        Route::get('/{sale}', 'show')->middleware('permission:sale-list|sale-return|register-use')->name('show');
        Route::post('/{sale}/void', 'void')->middleware('permission:sale-void')->name('void');
        // a cashier without sale-return needs a manager PIN (ManagerOverride)
        Route::post('/{sale}/returns', 'storeReturn')->middleware('permission:sale-return|register-use')->name('returns');
    });

    Route::prefix('register/held')->name('register.held.')->controller(HeldSaleController::class)->middleware('permission:register-use')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('/{heldSale}', 'destroy')->name('destroy');
    });

    // ── Reports ─────────────────────────────────────────────────
    Route::get('/reports/sales', [ReportController::class, 'sales'])->middleware('permission:report-view')->name('reports.sales');
    Route::get('/reports/journal', [ReportController::class, 'journal'])->middleware('permission:report-view')->name('reports.journal');
    Route::get('/reports/daily-sales', [ReportController::class, 'dailySales'])->middleware('permission:report-view')->name('reports.daily-sales');
    Route::get('/reports/today', [ReportController::class, 'today'])->middleware('permission:report-view|register-use')->name('reports.today');

    // ── Purchasing ──────────────────────────────────────────────
    Route::prefix('purchase-orders')->name('purchase-orders.')->controller(PurchaseOrderController::class)->group(function () {
        Route::get('/', 'index')->middleware('permission:purchase-order-list')->name('index');
        Route::post('/', 'store')->middleware('permission:purchase-order-create')->name('store');
        Route::get('/{purchaseOrder}', 'show')->middleware('permission:purchase-order-list')->name('show');
        Route::put('/{purchaseOrder}', 'update')->middleware('permission:purchase-order-edit')->name('update');
        Route::delete('/{purchaseOrder}', 'destroy')->middleware('permission:purchase-order-edit')->name('destroy');
        Route::post('/{purchaseOrder}/order', 'order')->middleware('permission:purchase-order-edit')->name('order');
        Route::post('/{purchaseOrder}/cancel', 'cancel')->middleware('permission:purchase-order-edit')->name('cancel');
        Route::post('/{purchaseOrder}/receive', 'receive')->middleware('permission:purchase-order-receive')->name('receive');
    });

    // ── Modifier groups (F&B options / add-ons) ─────────────────────────────────────
    Route::prefix('modifier-groups')->name('modifier-groups.')->controller(ModifierGroupController::class)->group(function () {
        // the product form picks groups too
        Route::get('/', 'index')->middleware('permission:modifier-group-list|product-create|product-edit')->name('index');
        Route::post('/', 'store')->middleware('permission:modifier-group-create')->name('store');
        Route::get('/{modifierGroup}', 'show')->middleware('permission:modifier-group-list|modifier-group-edit')->name('show');
        Route::put('/{modifierGroup}', 'update')->middleware('permission:modifier-group-edit')->name('update');
        Route::delete('/{modifierGroup}', 'destroy')->middleware('permission:modifier-group-delete')->name('destroy');
    });

    // [make:module routes] — `php artisan make:module` adds new modules' routes above this line
});

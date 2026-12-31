<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\Platform\SubscriptionPlanController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TenantMemberController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseLocationController;
use App\Http\Controllers\WorkspaceController;
use App\Models\Tenant;
use Illuminate\Support\Facades\Route;

Route::bind('tenant', function (string $value): Tenant {
    return Tenant::query()->where('slug', $value)->firstOrFail();
});

Route::middleware(['auth', 'verified', 'platform.admin'])->prefix('platform')->name('platform.')->group(function (): void {
    Route::resource('plans', SubscriptionPlanController::class)->except(['show'])->scoped();
});

Route::get('/', HomeController::class)->name('home');
Route::post('/webhooks/midtrans', MidtransWebhookController::class)->name('webhooks.midtrans');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:3,1');
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/email/verify', EmailVerificationPromptController::class)->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:5,1')->name('workspaces.store');
    Route::get('/workspaces/{tenant:slug}', [WorkspaceController::class, 'show'])
        ->middleware('tenant.member')
        ->name('workspaces.show');

    Route::middleware(['tenant.member', 'audit.tenant'])->prefix('workspaces/{tenant:slug}')->name('workspaces.')->group(function (): void {
        Route::middleware(['tenant.owner', 'subscription.active'])->group(function (): void {
            Route::get('/members', [TenantMemberController::class, 'index'])->name('members.index');
            Route::post('/members', [TenantMemberController::class, 'store'])->name('members.store');
            Route::patch('/members/{user}', [TenantMemberController::class, 'update'])->name('members.update');
            Route::delete('/members/{user}', [TenantMemberController::class, 'destroy'])->name('members.destroy');
        });

        // Operational work and read-only master data: any workspace member.
        Route::middleware('subscription.active')->group(function (): void {
            Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
            Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
            Route::resource('branches', BranchController::class)->only(['index'])->scoped();
            Route::resource('branches.warehouses', WarehouseController::class)->only(['index'])->scoped();
            Route::resource('branches.warehouses.locations', WarehouseLocationController::class)->only(['index'])->scoped();
            Route::resource('categories', CategoryController::class)->only(['index'])->scoped();
            Route::resource('units', UnitController::class)->only(['index'])->scoped();
            Route::resource('products', ProductController::class)->only(['index'])->scoped();
            Route::resource('suppliers', SupplierController::class)->only(['index'])->scoped();
            Route::resource('customers', CustomerController::class)->only(['index'])->scoped();
            Route::resource('purchase-orders', PurchaseOrderController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update'])->scoped();
            Route::resource('sales-orders', SalesOrderController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update'])->scoped();
            Route::resource('stock-transfers', StockTransferController::class)->only(['index', 'create', 'store', 'show'])->scoped();
            Route::resource('stock-adjustments', StockAdjustmentController::class)->only(['index', 'create', 'store', 'show'])->scoped();

            Route::post('/purchase-orders/{purchase_order}/order', [PurchaseOrderController::class, 'markOrdered'])->scopeBindings()->name('purchase-orders.order');
            Route::post('/purchase-orders/{purchase_order}/receive', [PurchaseOrderController::class, 'receive'])->scopeBindings()->name('purchase-orders.receive');
            Route::post('/purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->scopeBindings()->name('purchase-orders.cancel');
            Route::post('/sales-orders/{sales_order}/confirm', [SalesOrderController::class, 'confirm'])->scopeBindings()->name('sales-orders.confirm');
            Route::post('/sales-orders/{sales_order}/fulfill', [SalesOrderController::class, 'fulfill'])->scopeBindings()->name('sales-orders.fulfill');
            Route::post('/sales-orders/{sales_order}/cancel', [SalesOrderController::class, 'cancel'])->scopeBindings()->name('sales-orders.cancel');
            Route::post('/stock-transfers/{stock_transfer}/post', [StockTransferController::class, 'post'])->scopeBindings()->name('stock-transfers.post');
            Route::post('/stock-transfers/{stock_transfer}/cancel', [StockTransferController::class, 'cancel'])->scopeBindings()->name('stock-transfers.cancel');
            Route::post('/stock-adjustments/{stock_adjustment}/post', [StockAdjustmentController::class, 'post'])->scopeBindings()->name('stock-adjustments.post');
            Route::post('/stock-adjustments/{stock_adjustment}/cancel', [StockAdjustmentController::class, 'cancel'])->scopeBindings()->name('stock-adjustments.cancel');
        });

        // Master data writes, billing, and audit history: workspace owner only.
        Route::middleware(['tenant.owner', 'subscription.active'])->group(function (): void {
            Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
            Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
            Route::post('/billing/subscribe', [BillingController::class, 'subscribe'])->name('billing.subscribe');
            Route::resource('branches', BranchController::class)->except(['index', 'show'])->scoped();
            Route::resource('branches.warehouses', WarehouseController::class)->except(['index', 'show'])->scoped();
            Route::resource('branches.warehouses.locations', WarehouseLocationController::class)->except(['index', 'show'])->scoped();
            Route::resource('categories', CategoryController::class)->except(['index', 'show'])->scoped();
            Route::resource('units', UnitController::class)->except(['index', 'show'])->scoped();
            Route::resource('products', ProductController::class)->except(['index', 'show'])->scoped();
            Route::resource('suppliers', SupplierController::class)->except(['index', 'show'])->scoped();
            Route::resource('customers', CustomerController::class)->except(['index', 'show'])->scoped();
        });
    });
});

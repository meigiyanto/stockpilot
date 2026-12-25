<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ProductController;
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

Route::view('/', 'dashboard')->name('dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:3,1');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::get('/workspaces/{tenant:slug}', [WorkspaceController::class, 'show'])
        ->middleware('tenant.member')
        ->name('workspaces.show');

    Route::middleware('tenant.member')->prefix('workspaces/{tenant:slug}')->name('workspaces.')->group(function (): void {
        Route::get('/members', [TenantMemberController::class, 'index'])->name('members.index');
        Route::post('/members', [TenantMemberController::class, 'store'])->name('members.store');
        Route::patch('/members/{user}', [TenantMemberController::class, 'update'])->name('members.update');
        Route::delete('/members/{user}', [TenantMemberController::class, 'destroy'])->name('members.destroy');

        Route::middleware('tenant.owner')->group(function (): void {
            Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
            Route::resource('branches', BranchController::class)->except(['show'])->scoped();
            Route::resource('branches.warehouses', WarehouseController::class)->except(['show'])->scoped();
            Route::resource('branches.warehouses.locations', WarehouseLocationController::class)->except(['show'])->scoped();
            Route::resource('categories', CategoryController::class)->except(['show'])->scoped();
            Route::resource('units', UnitController::class)->except(['show'])->scoped();
            Route::resource('products', ProductController::class)->except(['show'])->scoped();
        });
    });
});

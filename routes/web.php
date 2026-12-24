<?php

use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'dashboard')->name('dashboard');

Route::middleware('auth')->group(function (): void {
    Route::get('/workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::get('/workspaces/{tenant:slug}', [WorkspaceController::class, 'show'])
        ->middleware('tenant.member')
        ->name('workspaces.show');
});

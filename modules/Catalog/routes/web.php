<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\DashboardController;
use Modules\Catalog\Http\ReleaseController;
use Modules\Catalog\Http\RequestController;
use Modules\Catalog\Http\SettingsController;

/*
| Routes of the public page for members, wrapped in "web", "auth" and "module:catalog" by the
| service provider. See documentation/CATALOG.md.
*/

Route::pattern('catalogRequest', '[0-9]+');

Route::prefix('catalog')->name('catalog.')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::middleware('can:catalog.requests')->group(function () {
        Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
        Route::get('/requests/{catalogRequest}', [RequestController::class, 'show'])->name('requests.show');
        Route::post('/requests/{catalogRequest}/accept', [RequestController::class, 'accept'])->middleware('can:loans.manage')->name('requests.accept');
        Route::post('/requests/{catalogRequest}/decline', [RequestController::class, 'decline'])->name('requests.decline');
    });

    Route::middleware('can:catalog.manage')->group(function () {
        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::put('/portals', [SettingsController::class, 'toggle'])->name('portals.toggle');
    });

    Route::put('/release', ReleaseController::class)->middleware('can:inventory.edit')->name('release');
});

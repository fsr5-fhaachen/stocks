<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Public\HelperPageController;
use Modules\Events\Http\Public\NoIndex;
use Modules\Events\Http\Public\SignupController;

/*
| Pages of shift plans without login (documentation/EVENTS.md#anmeldung): the signup link of a plan
| and the personal link of each helper. Wrong keys answer 404.
*/

Route::middleware(NoIndex::class)->group(function () {
    Route::get('/schichten/abgemeldet', [HelperPageController::class, 'gone'])->name('events.helper.gone');

    Route::prefix('/schichten/ich/{helper}/{key}')->where(['helper' => '[0-9]+', 'key' => '[A-Za-z0-9_-]{43}'])->name('events.helper.')->group(function () {
        Route::middleware('throttle:shift-helper')->group(function () {
            Route::get('/', [HelperPageController::class, 'show'])->name('show');
            Route::get('/zeiten', [HelperPageController::class, 'times'])->name('times');
            Route::get('/wuensche', [HelperPageController::class, 'wishes'])->name('wishes');
            Route::get('/kalender.ics', [HelperPageController::class, 'calendar'])->name('calendar');
        });
        Route::middleware('throttle:shift-helper-write')->group(function () {
            Route::put('/zeiten', [HelperPageController::class, 'saveTimes'])->name('times.save');
            Route::put('/wuensche', [HelperPageController::class, 'saveWishes'])->name('wishes.save');
            Route::delete('/', [HelperPageController::class, 'destroy'])->name('destroy');
        });
    });

    Route::prefix('/schichten/{plan}/{token}')->where(['plan' => '[0-9]+', 'token' => '[A-Za-z0-9_-]{43}'])->name('events.signup.')->group(function () {
        Route::get('/', [SignupController::class, 'show'])->middleware('throttle:shift-signup')->name('show');
        Route::post('/', [SignupController::class, 'store'])->middleware('throttle:shift-signup-store')->name('store');
        Route::post('/anderer', [SignupController::class, 'other'])->middleware('throttle:shift-signup-store')->name('other');
    });
});

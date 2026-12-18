<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\AssignmentController;
use Modules\Events\Http\EventController;
use Modules\Events\Http\HelperController;
use Modules\Events\Http\SettingsController;
use Modules\Events\Http\ShiftPlanController;

/*
| Routes of the event module, behind login and the module switch (EventsServiceProvider).
*/

Route::patterns(['event' => '[0-9]+', 'shift' => '[0-9]+']);

Route::name('events.')->group(function () {
    Route::middleware('can:events.view')->group(function () {
        Route::get('/events', [EventController::class, 'index'])->name('index');
        // tab "Schichtplan": the plan as json, changes through the policy ("manageShifts")
        Route::get('/events/{event}/plan/data', [ShiftPlanController::class, 'show'])->name('plan.show');
        // tab "Helfende": names and addresses only with "manageShifts"
        Route::get('/events/{event}/helpers/data', [HelperController::class, 'show'])->name('helpers.show');
        Route::get('/events/{event}/{tab?}', [EventController::class, 'show'])->where('tab', '[a-z-]+')->name('show');
    });

    Route::middleware('can:events.manage')->group(function () {
        Route::get('/events/settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('/events/settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    Route::middleware('can:events.create')->group(function () {
        Route::post('/events', [EventController::class, 'store'])->name('store');
    });
    // the policy decides: "events.manage" or the organizing team
    Route::put('/events/{event}', [EventController::class, 'update'])->name('update');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('destroy');

    Route::prefix('/events/{event}/plan')->name('plan.')->group(function () {
        Route::put('/', [ShiftPlanController::class, 'save'])->name('save');
        Route::delete('/', [ShiftPlanController::class, 'destroy'])->name('destroy');
        Route::get('/pdf', [ShiftPlanController::class, 'pdf'])->name('pdf');
        Route::get('/earlier', [ShiftPlanController::class, 'earlier'])->name('earlier');
        Route::put('/columns', [ShiftPlanController::class, 'columns'])->name('columns');
        Route::post('/series', [ShiftPlanController::class, 'storeSeries'])->name('series');
        Route::post('/shifts', [ShiftPlanController::class, 'storeShift'])->name('shifts.store');
        Route::put('/shifts/{shift}', [ShiftPlanController::class, 'updateShift'])->name('shifts.update');
        Route::patch('/shifts/{shift}/move', [ShiftPlanController::class, 'moveShift'])->name('shifts.move');
        Route::delete('/shifts/{shift}', [ShiftPlanController::class, 'destroyShift'])->name('shifts.destroy');
        // mode "Einteilen"
        Route::get('/assignments', [AssignmentController::class, 'show'])->name('assignments');
        Route::post('/draw', [AssignmentController::class, 'draw'])->name('draw');
        Route::get('/shifts/{shift}/candidates', [AssignmentController::class, 'candidates'])->name('candidates');
        Route::post('/shifts/{shift}/assignments', [AssignmentController::class, 'assign'])->name('assign');
        Route::delete('/assignments/{assignment}', [AssignmentController::class, 'unassign'])->name('unassign')->where('assignment', '[0-9]+');
        Route::put('/publish', [AssignmentController::class, 'publish'])->name('publish');
        Route::delete('/publish', [AssignmentController::class, 'withdraw'])->name('withdraw');
    });

    // signup link and helpers (policy "manageShifts")
    Route::prefix('/events/{event}/helpers')->name('helpers.')->where(['helper' => '[0-9]+'])->group(function () {
        Route::put('/link', [HelperController::class, 'saveLink'])->name('link');
        Route::post('/link/reissue', [HelperController::class, 'reissueLink'])->name('link.reissue');
        Route::get('/link/qr.svg', [HelperController::class, 'qr'])->name('qr');
        Route::get('/link/aushang.pdf', [HelperController::class, 'poster'])->name('poster');
        Route::post('/', [HelperController::class, 'store'])->name('store');
        Route::delete('/', [HelperController::class, 'destroy'])->name('destroy-many');
        Route::put('/{helper}', [HelperController::class, 'update'])->name('update');
        Route::delete('/{helper}', [HelperController::class, 'destroy'])->name('destroy');
        Route::post('/{helper}/reissue', [HelperController::class, 'reissue'])->name('reissue');
        Route::post('/{helper}/send-link', [HelperController::class, 'sendLink'])->name('send-link');
    });
});

// old addresses of the events in the loan module (bookmarks, links in mails)
Route::permanentRedirect('/loans/events', '/events');
Route::get('/loans/events/{event}', fn (int $event) => redirect("/events/{$event}", 301));

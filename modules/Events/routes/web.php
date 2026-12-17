<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\EventController;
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
        Route::get('/events/{event}/{tab?}', [EventController::class, 'show'])->where('tab', '[a-z-]+')->name('show');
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
        Route::put('/columns', [ShiftPlanController::class, 'columns'])->name('columns');
        Route::post('/series', [ShiftPlanController::class, 'storeSeries'])->name('series');
        Route::post('/shifts', [ShiftPlanController::class, 'storeShift'])->name('shifts.store');
        Route::put('/shifts/{shift}', [ShiftPlanController::class, 'updateShift'])->name('shifts.update');
        Route::patch('/shifts/{shift}/move', [ShiftPlanController::class, 'moveShift'])->name('shifts.move');
        Route::delete('/shifts/{shift}', [ShiftPlanController::class, 'destroyShift'])->name('shifts.destroy');
    });
});

// old addresses of the events in the loan module (bookmarks, links in mails)
Route::permanentRedirect('/loans/events', '/events');
Route::get('/loans/events/{event}', fn (int $event) => redirect("/events/{$event}", 301));

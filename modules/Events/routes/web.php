<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\EventController;

/*
| Routes of the event module, behind login and the module switch (EventsServiceProvider).
*/

Route::pattern('event', '[0-9]+');

Route::name('events.')->group(function () {
    Route::middleware('can:events.view')->group(function () {
        Route::get('/events', [EventController::class, 'index'])->name('index');
        Route::get('/events/{event}/{tab?}', [EventController::class, 'show'])->where('tab', '[a-z-]+')->name('show');
    });

    Route::middleware('can:events.create')->group(function () {
        Route::post('/events', [EventController::class, 'store'])->name('store');
    });
    // the policy decides: "events.manage" or the organizing team
    Route::put('/events/{event}', [EventController::class, 'update'])->name('update');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('destroy');
});

// old addresses of the events in the loan module (bookmarks, links in mails)
Route::permanentRedirect('/loans/events', '/events');
Route::get('/loans/events/{event}', fn (int $event) => redirect("/events/{$event}", 301));

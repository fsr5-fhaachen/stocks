<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Http\CatalogController;
use Modules\Catalog\Http\GuestRequestController;
use Modules\Catalog\Http\UnlockController;

/*
| Routes without login (documentation/CATALOG.md): the two portals with catalog, page of an entry,
| free times, the check of the cart and the request form; the password page of the council
| portal; the photos (signed links) and the page of a request (link with token from the e-mail).
*/

foreach (Portal::cases() as $portal) {
    Route::prefix($portal->path())->name("catalog.{$portal->value}.")->middleware('catalog.portal:'.$portal->value)->group(function () use ($portal) {
        if ($portal === Portal::Councils) {
            Route::get('/zugang', [UnlockController::class, 'show'])->name('unlock');
            Route::post('/zugang', [UnlockController::class, 'store'])->middleware('throttle:catalog-unlock')->name('unlock.store');
        }
        Route::get('/', [CatalogController::class, 'index'])->middleware('throttle:120,1')->name('index');
        Route::get('/g/{item}', [CatalogController::class, 'show'])->whereNumber('item')->middleware('throttle:120,1')->name('item');
        Route::get('/frei', [CatalogController::class, 'availability'])->middleware('throttle:60,1')->name('availability');
        Route::get('/auswahl', [CatalogController::class, 'selection'])->middleware('throttle:60,1')->name('selection');
        Route::get('/anfrage', [GuestRequestController::class, 'create'])->name('request');
        Route::post('/anfrage', [GuestRequestController::class, 'store'])->middleware('throttle:catalog-requests')->name('request.store');
    });
}

Route::get('/verleih-fotos/{photo}', [CatalogController::class, 'photo'])->whereNumber('photo')->middleware('signed:relative')->name('catalog.photo');

Route::get('/anfrage/gesendet', [GuestRequestController::class, 'sent'])->name('catalog.request.sent');
Route::post('/anfrage/gesendet/mail', [GuestRequestController::class, 'resend'])->middleware('throttle:3,10')->name('catalog.request.resend');
Route::get('/anfrage/{catalogRequest}/{token}', [GuestRequestController::class, 'show'])
    ->where(['catalogRequest' => '[0-9]+', 'token' => '[A-Za-z0-9]{43}'])->middleware('throttle:30,1')->name('catalog.request.show');

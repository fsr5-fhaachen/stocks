<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\MailSettingsController;
use App\Http\Controllers\Admin\ModuleController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Inventory\CaptureController;
use App\Http\Controllers\Inventory\CategoryController;
use App\Http\Controllers\Inventory\ComponentController;
use App\Http\Controllers\Inventory\ConditionController;
use App\Http\Controllers\Inventory\ContentsPdfController;
use App\Http\Controllers\Inventory\DuplicateController;
use App\Http\Controllers\Inventory\ItemBatchController;
use App\Http\Controllers\Inventory\ItemController;
use App\Http\Controllers\Inventory\ItemHistoryController;
use App\Http\Controllers\Inventory\ItemPhotoController;
use App\Http\Controllers\Inventory\LocationController;
use App\Http\Controllers\Inventory\MoveController;
use App\Http\Controllers\Inventory\ScanController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\UnitController;
use App\Http\Controllers\Labels\DemoSheetController;
use App\Http\Controllers\Labels\PrintController;
use App\Http\Controllers\Labels\PrinterController;
use App\Http\Controllers\Labels\PrinterModelController;
use App\Http\Controllers\Labels\ReservedNumberController;
use App\Http\Controllers\Labels\TemplateController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\ShortLinkController;
use App\Http\Controllers\WebAppController;
use App\Support\Branding;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Routes of the core
|--------------------------------------------------------------------------
|
| Modules register their own routes in modules/<Module>/routes/web.php behind
| the middleware "module:<key>".
|
*/

Route::get('/setup', [SetupController::class, 'show'])->name('setup.show');

// logos, favicon and icon of the settings, also for guests (login page, browser tab)
Route::get('/branding/{kind}', [BrandingController::class, 'show'])->whereIn('kind', array_keys(Branding::KINDS))->name('branding.show');
Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:10,1')->name('setup.store');

// web app: manifest and icons from the logo, also for guests (added to the home screen before login);
// the service worker for push lies in public/sw.js
Route::get('/manifest.webmanifest', [WebAppController::class, 'manifest'])->name('web-app.manifest');
Route::get('/web-app/icon-{size}.png', [WebAppController::class, 'icon'])->whereNumber('size')->name('web-app.icon');

// short links in the codes of labels: the full page when logged in, otherwise a public view
// (documentation/LABELS.md); limited, so nobody tries out the inventory
Route::get('/s/{code}', [ShortLinkController::class, 'show'])->where('code', '[^/]+')->middleware('throttle:short-links')->name('short-link');
Route::get('/s-photos/{photo}', [ShortLinkController::class, 'photo'])->middleware('signed:relative')->name('short-link.photo');

// the address of the instance: dashboard for members, start page of a module or login for guests
Route::get('/', HomeController::class)->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');

    Route::get('/invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/invitation/{token}', [InvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitation.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // notifications and push of the own account (documentation/NOTIFICATIONS.md)
    Route::put('/profile/notifications', [ProfileController::class, 'notifications'])->name('profile.notifications');
    Route::post('/profile/push', [ProfileController::class, 'subscribe'])->middleware('throttle:10,60')->name('profile.push');
    Route::delete('/profile/push', [ProfileController::class, 'unsubscribe'])->name('profile.push.destroy');
    Route::post('/profile/notify-test', [ProfileController::class, 'test'])->middleware('throttle:10,1')->name('profile.notify-test');

    Route::get('/styleguide', fn () => Inertia::render('Styleguide'))->middleware('can:settings.manage')->name('styleguide');

    // inventory, see documentation/INVENTORY.md
    Route::prefix('inventory')->name('inventory.')->middleware('can:inventory.view')->group(function () {
        Route::get('/items', [ItemController::class, 'index'])->name('items.index');
        Route::get('/misplaced', [ItemController::class, 'misplaced'])->name('items.misplaced');
        Route::get('/lookup', [ItemController::class, 'lookup'])->name('lookup');
        Route::get('/places', [ItemController::class, 'places'])->name('places');
        Route::get('/stats', [ItemController::class, 'stats'])->name('stats');
        Route::get('/items/{item}/contents', [ItemController::class, 'contents'])->name('items.contents');
        Route::get('/photos/{photo}', [ItemPhotoController::class, 'show'])->name('photos.show');
        Route::get('/scan', [ScanController::class, 'show'])->name('scan');
        // bulk items: in "Eingang", below minimum or target (documentation/INVENTORY.md#mengenartikel)
        Route::get('/bulk-items', [StockController::class, 'index'])->name('bulk-items');
        Route::get('/stock-in', [StockController::class, 'legacy'])->name('stock-in');
        Route::get('/items/{item}/contents.pdf', [ContentsPdfController::class, 'show'])->name('items.contents-pdf');

        Route::middleware('can:inventory.edit')->group(function () {
            // guided capture: data, photos, place, label, create and print (documentation/INVENTORY.md)
            Route::get('/capture', [CaptureController::class, 'show'])->name('capture');
            Route::post('/capture/preview', [CaptureController::class, 'preview'])->name('capture.preview');
            Route::post('/capture', [CaptureController::class, 'store'])->name('capture.store');
            Route::get('/capture/product', [CaptureController::class, 'product'])->middleware('throttle:30,1')->name('capture.product');
            Route::get('/capture/product/{gtin}/images/{index}', [CaptureController::class, 'productImage'])
                ->whereNumber(['gtin', 'index'])->middleware('throttle:60,1')->name('capture.product-image');
            Route::get('/items/create', [ItemController::class, 'create'])->name('items.create');
            Route::post('/items', [ItemController::class, 'store'])->name('items.store');
            Route::get('/items/{item}/edit', [ItemController::class, 'edit'])->name('items.edit');
            Route::put('/items/{item}', [ItemController::class, 'update'])->name('items.update');
            Route::post('/items/{item}/no-label', [ItemController::class, 'noLabel'])->name('items.no-label');
            // duplicating, with its contents (documentation/INVENTORY.md#duplizieren)
            Route::post('/items/{item}/duplicate/preview', [DuplicateController::class, 'preview'])->name('items.duplicate.preview');
            Route::post('/items/{item}/duplicate', [DuplicateController::class, 'store'])->name('items.duplicate');
            // actions on the items chosen in the list (documentation/INVENTORY.md#mehrfachaktionen)
            Route::post('/batch/duplicate', [ItemBatchController::class, 'duplicate'])->name('items.batch.duplicate');
            Route::post('/batch/category', [ItemBatchController::class, 'category'])->name('items.batch.category');
            Route::post('/batch/no-label', [ItemBatchController::class, 'noLabel'])->name('items.batch.no-label');
            Route::post('/items/{item}/photos', [ItemPhotoController::class, 'store'])->name('items.photos.store');
            Route::post('/items/{item}/photos/{photo}/cover', [ItemPhotoController::class, 'cover'])->scopeBindings()->name('items.photos.cover');
            Route::delete('/items/{item}/photos/{photo}', [ItemPhotoController::class, 'destroy'])->scopeBindings()->name('items.photos.destroy');
            // stock of bulk items: "Nachbuchen" (Erfassen) with its search, target of a place (documentation/INVENTORY.md)
            Route::get('/stock-in/search', [StockController::class, 'search'])->name('stock-in.search');
            Route::post('/stock-in', [StockController::class, 'receive'])->name('stock-in.store');
            Route::post('/items/{item}/stocks', [StockController::class, 'update'])->name('items.stocks.update');
            Route::post('/stocks/target', [StockController::class, 'target'])->name('stocks.target');
        });

        Route::get('/items/{item}', [ItemController::class, 'show'])->name('items.show');

        Route::middleware('can:inventory.move')->group(function () {
            Route::get('/move', [MoveController::class, 'create'])->name('move');
            Route::post('/move', [MoveController::class, 'store'])->name('move.store');
            Route::post('/items/{item}/return-home', [ItemController::class, 'returnHome'])->name('items.return-home');
            Route::post('/items/{item}/condition', [ItemController::class, 'changeCondition'])->name('items.condition');
            Route::post('/batch/move', [ItemBatchController::class, 'move'])->name('items.batch.move');
            Route::post('/batch/condition', [ItemBatchController::class, 'condition'])->name('items.batch.condition');
            Route::post('/items/{item}/consume', [ItemController::class, 'consume'])->name('items.consume');
            Route::post('/stocks/fill', [StockController::class, 'fill'])->name('stocks.fill');
            // components ("Bestandteile"): what is missing now, complete again
            Route::post('/items/{item}/components/check', [ComponentController::class, 'check'])->name('items.components.check');
            // "+" at a place: out of "Eingang" (at "Eingang" itself: Wareneingang, inventory.edit)
            Route::post('/items/{item}/stocks/add', [StockController::class, 'add'])->name('items.stocks.add');
        });

        Route::middleware('can:inventory.retire')->group(function () {
            Route::post('/items/{item}/retire', [ItemController::class, 'retire'])->name('items.retire');
            Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');
            Route::post('/batch/retire', [ItemBatchController::class, 'retire'])->name('items.batch.retire');
            Route::post('/batch/delete', [ItemBatchController::class, 'destroy'])->name('items.batch.delete');
        });

        Route::middleware('can:inventory.history.delete')->scopeBindings()->group(function () {
            Route::delete('/items/{item}/movements/{movement}', [ItemHistoryController::class, 'destroyMovement'])->name('items.movements.destroy');
            Route::delete('/items/{item}/condition-changes/{conditionChange}', [ItemHistoryController::class, 'destroyConditionChange'])->name('items.condition-changes.destroy');
        });

        Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
        Route::get('/locations/{location}', [LocationController::class, 'show'])->name('locations.show');

        Route::middleware('can:locations.manage')->group(function () {
            Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');
            Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
            Route::delete('/locations/{location}', [LocationController::class, 'destroy'])->name('locations.destroy');

            Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        });

        Route::middleware('can:inventory.options.manage')->group(function () {
            Route::get('/conditions', [ConditionController::class, 'index'])->name('conditions.index');
            Route::post('/conditions', [ConditionController::class, 'store'])->name('conditions.store');
            Route::put('/conditions/{condition}', [ConditionController::class, 'update'])->name('conditions.update');
            Route::delete('/conditions/{condition}', [ConditionController::class, 'destroy'])->name('conditions.destroy');

            Route::get('/units', [UnitController::class, 'index'])->name('units.index');
            Route::post('/units', [UnitController::class, 'store'])->name('units.store');
            Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update');
            Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');
        });
    });

    // labels, see documentation/LABELS.md
    Route::prefix('labels')->name('labels.')->group(function () {
        Route::middleware('can:labels.print')->group(function () {
            Route::get('/print', [PrintController::class, 'create'])->name('print');
            Route::post('/printed', [PrintController::class, 'printed'])->name('printed');
            Route::post('/confirm-address', [PrintController::class, 'confirmAddress'])->name('confirm-address');
            Route::get('/images/{name}', [TemplateController::class, 'showImage'])->where('name', '[A-Za-z0-9._-]+')->name('images.show');

            Route::get('/reserved', [ReservedNumberController::class, 'index'])->name('reserved.index');
            Route::post('/reserved', [ReservedNumberController::class, 'store'])->name('reserved.store');
            Route::post('/reserved/release', [ReservedNumberController::class, 'release'])->name('reserved.release');
            // test label sheet of the demo data (documentation/DEMO.md)
            Route::get('/demo-sheet.pdf', [DemoSheetController::class, 'show'])->name('demo-sheet');
        });

        Route::middleware('can:labels.manage')->group(function () {
            Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
            Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
            Route::get('/templates/{template}/edit', [TemplateController::class, 'edit'])->name('templates.edit');
            Route::put('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
            Route::post('/templates/{template}/duplicate', [TemplateController::class, 'duplicate'])->name('templates.duplicate');
            Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
            Route::post('/images', [TemplateController::class, 'storeImage'])->name('images.store');

            Route::get('/printers', [PrinterController::class, 'index'])->name('printers.index');
            Route::post('/printers', [PrinterController::class, 'store'])->name('printers.store');
            Route::put('/printers/{printer}', [PrinterController::class, 'update'])->name('printers.update');
            Route::delete('/printers/{printer}', [PrinterController::class, 'destroy'])->name('printers.destroy');
            Route::post('/printer-models', [PrinterModelController::class, 'store'])->name('printer-models.store');
            Route::put('/printer-models/{printerModel}', [PrinterModelController::class, 'update'])->name('printer-models.update');
            Route::delete('/printer-models/{printerModel}', [PrinterModelController::class, 'destroy'])->name('printer-models.destroy');
        });
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:users.view')->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users/invite', [UserController::class, 'invite'])->middleware('can:users.invite')->name('users.invite');
            Route::delete('/invitations/{invitation}', [UserController::class, 'destroyInvitation'])->middleware('can:users.invite')->name('invitations.destroy');
            // changing roles additionally needs roles.manage and is checked by the action (grant rule)
            Route::put('/users/{user}', [UserController::class, 'update'])->middleware('can:users.manage')->name('users.update');
            Route::post('/users/{user}/reset-pin', [UserController::class, 'resetPin'])->middleware('can:users.manage')->name('users.reset-pin');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('can:users.delete')->name('users.destroy');
        });

        Route::middleware('can:roles.manage')->group(function () {
            Route::resource('roles', RoleController::class)->except('show');
        });

        Route::middleware('can:modules.manage')->group(function () {
            Route::get('/modules', [ModuleController::class, 'index'])->name('modules.index');
            Route::put('/modules/{key}', [ModuleController::class, 'update'])->name('modules.update');
        });

        Route::middleware('can:settings.manage')->group(function () {
            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('/settings/branding', [BrandingController::class, 'update'])->name('settings.branding');
            Route::get('/mail', [MailSettingsController::class, 'edit'])->name('mail.edit');
            Route::put('/mail', [MailSettingsController::class, 'update'])->name('mail.update');
            Route::post('/mail/check', [MailSettingsController::class, 'check'])->name('mail.check');
            Route::post('/mail/test', [MailSettingsController::class, 'test'])->middleware('throttle:10,1')->name('mail.test');
            Route::get('/mail/preview', [MailSettingsController::class, 'preview'])->name('mail.preview');
            Route::post('/mail/retry', [MailSettingsController::class, 'retry'])->name('mail.retry');
        });

        Route::get('/audit-log', [AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit-log');
    });
});

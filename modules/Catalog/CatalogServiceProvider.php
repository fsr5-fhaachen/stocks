<?php

namespace Modules\Catalog;

use App\Support\Extensions\DashboardTiles;
use App\Support\Extensions\DemoData;
use App\Support\Extensions\GuestHome;
use App\Support\Extensions\ItemExtensions;
use App\Support\Extensions\Navigation;
use App\Support\Modules\ModuleRegistry;
use App\Support\Notifications\NotificationEvents;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Catalog\Actions\WithdrawAcceptance;
use Modules\Catalog\Http\HomeController;
use Modules\Catalog\Http\PortalAccess;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Support\CatalogDemo;
use Modules\Catalog\Support\CatalogReleaseFilter;
use Modules\Catalog\Support\RequestBadge;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Loan;
use Modules\Loans\Support\LoanOrigins;

/**
 * Public page ("Öffentliche Seite", documentation/CATALOG.md): start page of guests, the public
 * loan portal and the one for councils behind a password, catalog with free times, requests that
 * become draft loans. Needs the loan module.
 */
class CatalogServiceProvider extends ServiceProvider
{
    /**
     * Key of the module, as in module.json.
     *
     * @var string
     */
    public const KEY = 'catalog';

    public function boot(Navigation $navigation, DashboardTiles $dashboardTiles, ItemExtensions $items, Settings $settings, DemoData $demoData, NotificationEvents $events, GuestHome $guestHome, Router $router, LoanOrigins $origins): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');

        $router->aliasMiddleware('catalog.portal', PortalAccess::class);
        Route::middleware(['web', 'auth', 'module:'.self::KEY])->group(__DIR__.'/routes/web.php');
        // the portals, photos and the request link, without login
        Route::middleware(['web', 'module:'.self::KEY])->group(__DIR__.'/routes/public.php');
        $guestHome->set(HomeController::class, self::KEY);

        $settings->addDefaults([
            // portals: both off until switched on
            'catalog.public_enabled' => false,
            'catalog.councils_enabled' => false,
            // hash of the shared password of the council portal (Hash::make), never sent to a page
            'catalog.councils_password' => null,
            // short text below the title of the start page
            'catalog.intro' => null,
            // days until unconfirmed and declined requests are deleted (catalog:prune)
            'catalog.request_retention_days' => 30,
        ]);

        $navigation->add('loans', 'Anfragen', 'catalog.requests.index', 'inbox', 'catalog.requests', self::KEY, order: 15,
            badge: fn () => ($open = RequestBadge::count()) > 0 ? ['text' => $open === 1 ? '1 offen' : "{$open} offen", 'variant' => 'accent'] : null);
        $navigation->add('admin', 'Öffentliche Seite', 'catalog.settings', 'globe', 'catalog.manage', self::KEY, order: 49, group: 'settings');
        // the status of the portals is for everybody
        $dashboardTiles->add('Catalog::DashboardTile', null, self::KEY, order: 25);
        $items->addFilter(CatalogReleaseFilter::class, self::KEY);
        // "Aus Anfrage A-…" with link on the page of the loan
        $origins->add(fn (Loan $loan) => ($request = CatalogRequest::where('loan_id', $loan->id)->first())
            ? ['label' => 'Aus Anfrage', 'text' => $request->number, 'href' => route('catalog.requests.show', $request, absolute: false)]
            : null, self::KEY);
        // a cancelled draft of an accepted request: the guest hears of it
        Loan::updated(function (Loan $loan) {
            if ($loan->wasChanged('status') && $loan->status === LoanStatus::Cancelled && app(ModuleRegistry::class)->isActive(self::KEY)) {
                app(WithdrawAcceptance::class)->handle($loan);
            }
        });
        $demoData->add(CatalogDemo::class, self::KEY, order: 55);

        $events->add('catalog.request_new', 'Neue Anfrage', 'Verleih', NotificationEvents::MEMBERS, 'catalog.requests', self::KEY, ['mail' => false, 'push' => true],
            description: 'eine Anfrage der öffentlichen Seite wurde bestätigt');

        $this->registerLimits();
        $this->commands([Console\PruneCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('catalog:prune')->daily()->when(fn () => app(ModuleRegistry::class)->isActive(self::KEY));
        });
    }

    /**
     * Limits of the guest forms: posts of the request form and password tries per address.
     */
    private function registerLimits(): void
    {
        // tries with mistakes too; sent requests have their own limits (GuestRequestController)
        RateLimiter::for('catalog-requests', fn (Request $request) => Limit::perMinute(20)->by('ip:'.$request->ip()));
        // per address, and for all addresses together (many addresses must not guess either)
        RateLimiter::for('catalog-unlock', fn (Request $request) => [
            Limit::perMinute(5)->by('ip:'.$request->ip()),
            Limit::perHour(100)->by('all'),
        ]);
    }
}

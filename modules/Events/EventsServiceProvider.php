<?php

namespace Modules\Events;

use App\Support\Audit\AuditSubjects;
use App\Support\Extensions\DemoData;
use App\Support\Extensions\Navigation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Events\Models\Event;
use Modules\Events\Policies\EventPolicy;
use Modules\Events\Support\EventExtensions;
use Modules\Events\Support\EventsDemo;

/**
 * Event module ("Veranstaltungen"): events with a responsible member and an organizing team, a
 * page per event with tabs of other modules. See documentation/EVENTS.md.
 */
class EventsServiceProvider extends ServiceProvider
{
    /**
     * Key of the module, as in module.json.
     *
     * @var string
     */
    public const KEY = 'events';

    /**
     * Register the services of the module.
     */
    public function register(): void
    {
        // filled by other modules at boot (the loan module adds the tab "Material")
        $this->app->singleton(EventExtensions::class);
    }

    /**
     * Bootstrap the module.
     */
    public function boot(Navigation $navigation, AuditSubjects $auditSubjects, DemoData $demoData): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        Route::middleware(['web', 'auth', 'module:'.self::KEY])->group(__DIR__.'/routes/web.php');
        Gate::policy(Event::class, EventPolicy::class);

        $navigation->add('events', 'Veranstaltungen', 'events.index', 'champagne-glasses', 'events.view', self::KEY, order: 10);
        $demoData->add(EventsDemo::class, self::KEY, order: 45);
        $auditSubjects->register(Event::class);
    }
}

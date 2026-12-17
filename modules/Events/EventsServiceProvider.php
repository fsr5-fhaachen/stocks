<?php

namespace Modules\Events;

use App\Support\Audit\AuditSubjects;
use App\Support\Extensions\DemoData;
use App\Support\Extensions\Navigation;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Events\Console\PruneHelpersCommand;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Policies\EventPolicy;
use Modules\Events\Support\EventExtensions;
use Modules\Events\Support\EventsDemo;

/**
 * Event module ("Veranstaltungen"): events with a responsible member and an organizing team, a
 * page per event with its shift plan and tabs of other modules. See documentation/EVENTS.md.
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
     * Departments of the FH Aachen for the signup, plus one for everybody else.
     *
     * @var list<string>
     */
    public const DEPARTMENTS = [
        'FB 1 Architektur',
        'FB 2 Bauingenieurwesen',
        'FB 3 Chemie und Biotechnologie',
        'FB 4 Gestaltung',
        'FB 5 Elektrotechnik und Informationstechnik',
        'FB 6 Luft- und Raumfahrttechnik',
        'FB 7 Wirtschaftswissenschaften',
        'FB 8 Maschinenbau und Mechatronik',
        'FB 9 Medizintechnik und Technomathematik',
        'FB 10 Energietechnik',
        'Anderer / extern',
    ];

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
    public function boot(Navigation $navigation, AuditSubjects $auditSubjects, DemoData $demoData, EventExtensions $extensions, Settings $settings): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'events');
        Route::middleware(['web', 'auth', 'module:'.self::KEY])->group(__DIR__.'/routes/web.php');
        // signup link and personal links of helpers, without login
        Route::middleware(['web', 'module:'.self::KEY])->group(__DIR__.'/routes/public.php');
        Gate::policy(Event::class, EventPolicy::class);

        $navigation->add('events', 'Veranstaltungen', 'events.index', 'champagne-glasses', 'events.view', self::KEY, order: 10);
        $demoData->add(EventsDemo::class, self::KEY, order: 45);
        foreach ([Event::class, ShiftPlan::class, Shift::class] as $class) {
            $auditSubjects->register($class);
        }

        // the shift plan is a tab like those of other modules: its calendar loads its own data
        $extensions->addTab('schichtplan', 'Schichtplan', 'Events::ShiftsTab', 'clock', 'events.view', self::KEY, order: 10);
        $extensions->addTab('helfende', 'Helfende', 'Events::HelpersTab', 'users', 'events.view', self::KEY, order: 11);

        $settings->addDefaults([
            // days after the end of the event until helpers are deleted (events:prune)
            'events.helper_retention_days' => 90,
            'events.max_helpers_per_plan' => 500,
            'events.default_intro' => 'Trag dich ein, wann du Zeit hast und welche Schichten du gern machst.',
            // answer F16: chosen at the signup, its own list (not the councils of the loan module)
            'events.departments' => self::DEPARTMENTS,
        ]);
        $navigation->add('admin', 'Veranstaltungen', 'events.settings', 'champagne-glasses', 'events.manage', self::KEY, order: 47, group: 'settings');

        $this->registerLimits();
        $this->commands([PruneHelpersCommand::class]);
        // deadlines for personal data do not depend on the module switch
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('events:prune')->daily());
    }

    /**
     * Limits of the pages without login (documentation/EVENTS.md#schutz).
     */
    private function registerLimits(): void
    {
        RateLimiter::for('shift-signup', fn (Request $request) => Limit::perMinute(120)->by('ip:'.$request->ip()));
        RateLimiter::for('shift-signup-store', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip()));
        RateLimiter::for('shift-helper', fn (Request $request) => Limit::perMinute(120)->by('ip:'.$request->ip()));
        RateLimiter::for('shift-helper-write', fn (Request $request) => [
            Limit::perMinute(30)->by('helper:'.$request->ip().'|'.$request->route('helper')),
            Limit::perMinute(120)->by('ip:'.$request->ip()),
        ]);
    }
}

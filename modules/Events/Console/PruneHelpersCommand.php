<?php

namespace Modules\Events\Console;

use App\Support\Settings;
use Illuminate\Console\Command;
use Modules\Events\Models\ShiftHelper;

/**
 * Delete the helpers of shift plans whose event ended more than "events.helper_retention_days"
 * days ago, with their times, wishes and addresses (documentation/EVENTS.md#datenschutz). Shifts
 * and plans stay. Runs daily, also while the module is switched off.
 */
class PruneHelpersCommand extends Command
{
    protected $signature = 'events:prune';

    protected $description = 'Helferdaten vergangener Veranstaltungen löschen';

    public function handle(Settings $settings): int
    {
        $days = max(1, (int) $settings->get('events.helper_retention_days', 90));
        $deleted = 0;
        ShiftHelper::whereHas('plan.event', fn ($query) => $query->where('ends_at', '<', now()->subDays($days)))
            ->chunkById(200, function ($helpers) use (&$deleted) {
                foreach ($helpers as $helper) {
                    $helper->delete();
                    $deleted++;
                }
            });
        $this->info($deleted === 1 ? '1 Helferdatensatz gelöscht.' : "{$deleted} Helferdatensätze gelöscht.");

        return self::SUCCESS;
    }
}

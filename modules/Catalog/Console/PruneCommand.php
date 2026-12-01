<?php

namespace Modules\Catalog\Console;

use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Support\RequestBadge;

/**
 * Delete unconfirmed requests (from their creation) and declined ones (from the decision) after
 * "catalog.request_retention_days". Accepted requests stay with their loan.
 */
class PruneCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'catalog:prune';

    /**
     * @var string
     */
    protected $description = 'Unbestätigte und abgelehnte Anfragen der öffentlichen Seite nach der Löschfrist löschen';

    public function handle(Settings $settings): int
    {
        $before = now()->subDays(max(1, (int) $settings->get('catalog.request_retention_days', 30)));

        $count = CatalogRequest::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('status', RequestStatus::Unconfirmed)->where('created_at', '<', $before))
                ->orWhere(fn (Builder $query) => $query->where('status', RequestStatus::Declined)->where('decided_at', '<', $before)))
            ->get()
            ->each->delete()
            ->count();
        RequestBadge::forget();

        $this->info("{$count} Anfragen gelöscht.");

        return self::SUCCESS;
    }
}

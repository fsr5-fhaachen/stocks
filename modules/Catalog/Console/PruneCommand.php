<?php

namespace Modules\Catalog\Console;

use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Support\RequestBadge;
use Modules\Loans\Enums\LoanStatus;

/**
 * Delete unconfirmed requests (from their creation) and declined ones (from the decision) after
 * "catalog.request_retention_days"; accepted ones three months after their loan ended (returned or
 * cancelled) or, if the loan is gone, after the decision (decision of Maurice, 02.12.2026: the
 * personal data of a guest are kept as proof of the loan, then deleted).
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
    protected $description = 'Anfragen der öffentlichen Seite nach der Löschfrist löschen';

    /**
     * Months an accepted request stays after the end of its loan.
     *
     * @var int
     */
    public const ACCEPTED_MONTHS = 3;

    public function handle(Settings $settings): int
    {
        $before = now()->subDays(max(1, (int) $settings->get('catalog.request_retention_days', 30)));

        $count = CatalogRequest::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('status', RequestStatus::Unconfirmed)->where('created_at', '<', $before))
                ->orWhere(fn (Builder $query) => $query->where('status', RequestStatus::Declined)->where('decided_at', '<', $before))
                ->orWhere(fn (Builder $query) => $this->acceptedAndOver($query, now()->subMonths(self::ACCEPTED_MONTHS))))
            ->get()
            ->each->delete()
            ->count();
        RequestBadge::forget();

        $this->info("{$count} Anfragen gelöscht.");

        return self::SUCCESS;
    }

    /**
     * Accepted requests whose loan was returned or cancelled before the time, or is gone and was
     * decided before it.
     */
    private function acceptedAndOver(Builder $query, Carbon $before): void
    {
        $query->where('status', RequestStatus::Accepted)->where(fn (Builder $query) => $query
            ->whereHas('loan', fn (Builder $loan) => $loan
                ->where(fn (Builder $loan) => $loan->whereIn('status', [LoanStatus::Closed, LoanStatus::ClosedWithDefects])->where('returned_at', '<', $before))
                ->orWhere(fn (Builder $loan) => $loan->where('status', LoanStatus::Cancelled)->where('cancelled_at', '<', $before)))
            ->orWhere(fn (Builder $query) => $query->whereDoesntHave('loan')->where('decided_at', '<', $before)));
    }
}

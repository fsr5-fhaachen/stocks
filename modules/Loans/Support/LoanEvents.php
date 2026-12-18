<?php

namespace Modules\Loans\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Events\Contracts\EventInfoProvider;
use Modules\Events\Contracts\EventUsageProvider;
use Modules\Events\Models\Event;
use Modules\Loans\Enums\LoanKind;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Loan;

/**
 * What the loan module says about events: how many loans and internal loans ("Eigenbedarf") hang
 * on them, and that an event with loans stays saved.
 */
class LoanEvents implements EventInfoProvider, EventUsageProvider
{
    /**
     * {@inheritDoc}
     */
    public function badges(Collection $events, User $user): array
    {
        if (! $user->can('loans.view') || $events->isEmpty()) {
            return [];
        }

        $counts = Loan::whereIn('event_id', $events->modelKeys())->where('status', '!=', LoanStatus::Cancelled)
            ->selectRaw('event_id, count(*) as aggregate')->groupBy('event_id')->pluck('aggregate', 'event_id');

        return $counts->map(fn ($count) => [['text' => self::count((int) $count), 'variant' => 'neutral']])->all();
    }

    /**
     * {@inheritDoc}
     */
    public function facts(Event $event, User $user): array
    {
        if (! $user->can('loans.view')) {
            return [];
        }

        $loans = Loan::where('event_id', $event->id)->where('status', '!=', LoanStatus::Cancelled)->get(['id', 'kind']);
        $internal = $loans->where('kind', LoanKind::Internal)->count();
        $text = $loans->isEmpty() ? 'Noch keine Buchungen' : self::count($loans->count()).($internal ? ", davon {$internal} Eigenbedarf" : '');

        return [['label' => 'Material', 'text' => $text, 'href' => "/events/{$event->id}/material"]];
    }

    /**
     * {@inheritDoc}
     */
    public function blocksDeletion(Event $event): ?string
    {
        return Loan::where('event_id', $event->id)->exists() ? 'Die Veranstaltung hat Buchungen und bleibt gespeichert.' : null;
    }

    private static function count(int $count): string
    {
        return $count === 1 ? '1 Buchung' : "{$count} Buchungen";
    }
}

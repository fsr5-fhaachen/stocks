<?php

namespace Modules\Loans\Support;

use App\Support\Extensions\ItemFilterProvider;
use Illuminate\Database\Eloquent\Builder;
use Modules\Loans\Actions\StowItem;
use Modules\Loans\Models\LoanItem;

/**
 * Filter "Verleih" of the item list (App\Support\Extensions\ItemExtensions::addFilter()): what is
 * lent right now, overdue, missing after a return, back but not put away or not inspected yet, and
 * what is free of all that. A bulk item counts as soon as some of its pieces are concerned.
 */
class LoanStatusFilter implements ItemFilterProvider
{
    /**
     * {@inheritDoc}
     */
    public function key(): string
    {
        return 'loan';
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return 'Verleih';
    }

    /**
     * {@inheritDoc}
     */
    public function options(): array
    {
        return [
            ['value' => 'available', 'label' => 'Nicht verliehen'],
            ['value' => 'issued', 'label' => 'Ausgegeben'],
            ['value' => 'overdue', 'label' => 'Überfällig'],
            ['value' => 'missing', 'label' => 'Vermisst'],
            ['value' => 'unchecked', 'label' => 'Ungeprüft zurück'],
            ['value' => 'stow', 'label' => 'Noch nicht eingeräumt'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function apply(Builder $items, string $value): void
    {
        $id = $items->qualifyColumn('id');

        match ($value) {
            // neither out nor missing
            'available' => $items->whereNotIn($id, LoanAwayItems::issuedRows()->select('item_id'))
                ->whereNotIn($id, LoanItem::query()->stillMissing()->select('item_id')),
            'issued' => $items->whereIn($id, LoanAwayItems::issuedRows()->select('item_id')),
            'overdue' => $items->whereIn($id, LoanAwayItems::issuedRows()->whereHas('loan', fn (Builder $query) => $query->where('return_at', '<', now()))->select('item_id')),
            'missing' => $items->whereIn($id, LoanItem::query()->stillMissing()->select('item_id')),
            'unchecked' => $items->whereIn($id, LoanItem::query()->whereNotNull('returned_at')->whereNull('inspected_at')->select('item_id')),
            'stow' => $items->whereIn($id, StowItem::pending()->select('item_id')),
            default => null,
        };
    }
}

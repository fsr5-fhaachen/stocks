<?php

namespace Modules\Catalog\Support;

use App\Support\Extensions\ItemFilterProvider;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filter "Freigabe" of the item list (App\Support\Extensions\ItemExtensions::addFilter()): which
 * items the public page shows, in which portal.
 */
class CatalogReleaseFilter implements ItemFilterProvider
{
    /**
     * {@inheritDoc}
     */
    public function key(): string
    {
        return 'catalog';
    }

    /**
     * {@inheritDoc}
     */
    public function label(): string
    {
        return 'Freigabe';
    }

    /**
     * {@inheritDoc}
     */
    public function options(): array
    {
        return [
            ['value' => 'public', 'label' => 'Öffentlich'],
            ['value' => 'councils', 'label' => 'Für Fachschaftsräte'],
            ['value' => 'both', 'label' => 'Beide'],
            ['value' => 'none', 'label' => 'Keine'],
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function apply(Builder $items, string $value): void
    {
        $public = $items->qualifyColumn('catalog_public');
        $councils = $items->qualifyColumn('catalog_councils');

        match ($value) {
            'public' => $items->where($public, true),
            'councils' => $items->where($councils, true),
            'both' => $items->where($public, true)->where($councils, true),
            'none' => $items->where($public, false)->where($councils, false),
            default => null,
        };
    }
}

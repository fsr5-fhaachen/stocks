<?php

namespace App\Support\Extensions;

use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;

/**
 * A filter of the item list that a module adds, e.g. the loan status ("ausgegeben", "vermisst").
 * The core shows it as a group of the filters and passes the chosen value back; it never knows
 * what the value means. See ItemExtensions::addFilter().
 */
interface ItemFilterProvider
{
    /**
     * Query parameter of the filter, e.g. "loan".
     */
    public function key(): string;

    /**
     * Heading of the group, e.g. "Verleih".
     */
    public function label(): string;

    /**
     * Values to choose from.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(): array;

    /**
     * Restrict the query on items to the chosen value (one of options()).
     *
     * @param  Builder<Item>  $items
     */
    public function apply(Builder $items, string $value): void;
}

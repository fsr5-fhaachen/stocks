<?php

namespace App\Support\Inventory;

use App\Models\Item;
use App\Models\ItemComponent;
use App\Models\ItemUnit;
use Illuminate\Support\Facades\DB;

/**
 * Components of an item ("Bestandteile", documentation/INVENTORY.md): lines "quantity × name".
 * Single items and boxes keep each component apart; bulk items whose unit "hat Bestandteile" are
 * sets, their list describes one set and "missing" counts over all sets.
 */
class ItemComponents
{
    /**
     * Most components of one item.
     */
    public const MAX = 50;

    /**
     * Validation rules of the component list of the item form and the guided capture.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'components' => ['nullable', 'array', 'max:'.self::MAX],
            'components.*.name' => ['required', 'string', 'max:100'],
            'components.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ];
    }

    /**
     * Can the item have components: single items and boxes always, bulk items when their unit
     * "hat Bestandteile".
     */
    public static function allowed(Item $item): bool
    {
        return ! $item->isBulk() || ItemUnit::hasComponents($item->unit);
    }

    /**
     * Store the list of the form: lines in their order; a line with the same name as before keeps
     * what is missing of it. Null leaves the list as it is. A first list counts as checked
     * complete now.
     *
     * @param  list<array{name: string, quantity: int|string}>|null  $rows
     */
    public static function sync(Item $item, ?array $rows): void
    {
        if ($rows === null) {
            return;
        }
        $rows = self::allowed($item) ? array_values($rows) : [];

        DB::transaction(function () use ($item, $rows) {
            $old = $item->components()->get();
            $hadNone = $old->isEmpty();
            $kept = [];
            foreach ($rows as $position => $row) {
                $name = trim((string) $row['name']);
                $component = $old->first(fn (ItemComponent $component) => $component->name === $name && ! in_array($component->id, $kept, true))
                    ?? new ItemComponent(['missing' => 0]);
                $component->item_id = $item->id;
                $component->fill(['position' => $position, 'name' => $name, 'quantity' => (int) $row['quantity']]);
                $component->missing = min($component->missing, self::maxMissing($item, $component));
                $component->save();
                $kept[] = $component->id;
            }
            $item->components()->whereNotIn('id', $kept)->delete();

            if ($rows !== [] && $hadNone && ! $item->isBulk()) {
                $item->forceFill(['components_checked_at' => now()])->saveQuietly();
            }
        });
    }

    /**
     * Most that can be missing of a component: its quantity, at a set its quantity in all sets.
     */
    public static function maxMissing(Item $item, ItemComponent $component): int
    {
        return $component->quantity * ($item->isBulk() ? max(1, $item->quantity) : 1);
    }

    /**
     * Is a single item or box with components complete: nothing missing and checked as complete
     * since. Bulk sets have no such check, there "missing" alone counts.
     */
    public static function complete(Item $item): bool
    {
        $missing = (int) $item->components()->sum('missing');

        return $item->isBulk() ? $missing === 0 : $missing === 0 && $item->components_checked_at !== null;
    }

    /**
     * The components for the frontend.
     *
     * @return list<array{id: int, name: string, quantity: int, missing: int}>
     */
    public static function summary(Item $item): array
    {
        return $item->components->map(fn (ItemComponent $component) => $component->summary())->values()->all();
    }
}

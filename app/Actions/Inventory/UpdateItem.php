<?php

namespace App\Actions\Inventory;

use App\Enums\ItemKind;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Location;
use App\Models\User;
use App\Support\Extensions\ItemExtensions;
use App\Support\Inventory\ItemComponents;
use App\Support\Inventory\Placement;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Change the data and the home of an item. The quantity of a bulk item does not change here: its
 * stock changes through StockBook (Wareneingang, Zählen, Verbraucht). Turning a single item into a
 * bulk item puts the piece as stock at its place.
 *
 * Place and condition do not change here, see MoveItem and ChangeItemCondition.
 */
class UpdateItem
{
    public function __construct(private readonly ItemExtensions $extensions) {}

    /**
     * @param  array{name: string, description?: string|null, category_id?: int|null, kind: string, quantity?: int|null, unit?: string|null, is_container?: bool, public_contents?: bool, notes?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Item $item, array $data, Location|Item|null $home): Item
    {
        Placement::check($item, $home, 'home');

        $wasBulk = $item->isBulk();
        $oldQuantity = $item->quantity;
        $place = $item->place();
        $components = Arr::pull($data, 'components');
        $item->fill($data);

        // the stock of a bulk item changes through StockBook (Wareneingang, Zählen, Verbraucht),
        // never through the form
        if ($wasBulk && $item->isBulk()) {
            $item->quantity = $oldQuantity;
        }
        if ($wasBulk !== $item->isBulk()) {
            $this->ensureKindCanChange($item, $wasBulk, $oldQuantity);
        }
        if ($item->kind === ItemKind::Single) {
            $item->quantity = 1;
            $item->unit = null;
        }

        if (! $item->is_container && ($item->contents()->exists() || $item->stocksInside()->exists())) {
            throw ValidationException::withMessages(['is_container' => 'In der Box liegen noch Gegenstände. Räume sie erst aus.']);
        }

        return DB::transaction(function () use ($item, $home, $wasBulk, $place, $components) {
            $item->setHome($home);
            // single → bulk: the piece becomes the stock at its place; bulk → single: the piece
            // left (if any) gets the place of its stock
            if (! $wasBulk && $item->isBulk()) {
                $item->setPlace(null);
            }
            if ($wasBulk && ! $item->isBulk()) {
                $stock = $item->stocks()->where('quantity', '>', 0)->first();
                $item->setPlace($stock?->place());
                $item->quantity = 1;
            }
            $item->save();

            if (! $wasBulk && $item->isBulk() && $item->quantity > 0) {
                $stock = ItemStock::for($item, $place);
                $stock->quantity = $item->quantity;
                $stock->save();
            }
            if ($wasBulk && ! $item->isBulk()) {
                $item->stocks()->delete();
            }
            ItemComponents::sync($item, $components);

            return $item;
        });
    }

    /**
     * A change between single and bulk item only while nothing of it is lent, missing, waiting to
     * be put away or booked: loan rows count pieces of the kind they were made for. A single item
     * becomes one piece; a bulk item becomes a single item only with exactly one piece at one place.
     *
     * @throws ValidationException
     */
    private function ensureKindCanChange(Item $item, bool $wasBulk, int $oldQuantity): void
    {
        if ($lock = $this->extensions->lockOf($item)) {
            throw ValidationException::withMessages(['kind' => "{$lock} Die Art lässt sich erst danach ändern."]);
        }
        $away = $wasBulk
            ? $this->extensions->awayQuantity($item) > 0
            : $this->extensions->withoutAway(Item::whereKey($item->id))->doesntExist();
        if ($away) {
            throw ValidationException::withMessages(['kind' => "{$item->number} ist gerade weg (verliehen, vermisst oder noch nicht eingeräumt). Die Art lässt sich erst danach ändern."]);
        }
        if (($reservations = $this->extensions->reservationsOf($item)) !== []) {
            throw ValidationException::withMessages(['kind' => "{$item->number} ist gebucht: ".implode(' ', $reservations).' Die Art lässt sich erst ändern, wenn die Buchung erledigt ist.']);
        }

        if (! $wasBulk && (int) $item->quantity !== 1) {
            throw ValidationException::withMessages(['quantity' => "{$item->number} ist ein Einzelstück und wird zum Mengenartikel mit 1 Stück. Weitere Stücke kommen danach über Nachbuchen dazu."]);
        }
        if ($wasBulk && ($oldQuantity !== 1 || $item->stocks()->where('quantity', '>', 0)->count() > 1)) {
            $unit = $item->getOriginal('unit');
            throw ValidationException::withMessages(['kind' => "{$item->number} ist ein Mengenartikel mit {$oldQuantity} {$unit}. Zum Einzelstück wird er erst, wenn genau ein Stück an einer Stelle übrig ist."]);
        }
    }
}

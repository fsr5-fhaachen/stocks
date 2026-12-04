<?php

namespace App\Actions\Inventory;

use App\Enums\MovementType;
use App\Models\Item;
use App\Models\ItemPhoto;
use App\Support\Extensions\ItemExtensions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Delete an item that was created by mistake. Items that were moved, split, are used as box or are
 * kept by a module (e.g. listed in a loan, ItemExtensions::usedBy()) are retired instead, so their
 * history stays.
 */
class DeleteItem
{
    public function __construct(private readonly ItemExtensions $extensions) {}

    /**
     * @throws ValidationException
     */
    public function handle(Item $item): void
    {
        $hasHistory = $item->movements()->where('type', '!=', MovementType::Create)->exists()
            || $item->conditionChanges()->exists();
        $isUsed = Item::where('container_id', $item->id)->orWhere('home_container_id', $item->id)->orWhere('split_from_id', $item->id)->orWhere('merged_into_id', $item->id)->exists()
            || $item->stocksInside()->exists();

        if ($hasHistory || $isUsed) {
            throw ValidationException::withMessages(['item' => "{$item->number} hat schon eine Geschichte und kann nur ausgemustert werden."]);
        }
        // a loan (also a draft) keeps the item: the database would refuse the delete
        if (($usedBy = $this->extensions->usedBy($item)) !== null) {
            throw ValidationException::withMessages(['item' => "{$item->number} {$usedBy} und kann nur ausgemustert werden."]);
        }

        $paths = ItemPhoto::filesOf(ItemPhoto::where('item_id', $item->id)->get());
        $item->delete();
        if ($paths) {
            Storage::disk(ItemPhoto::DISK)->delete($paths);
        }
    }
}

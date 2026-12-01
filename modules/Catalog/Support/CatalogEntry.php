<?php

namespace Modules\Catalog\Support;

use App\Enums\ItemKind;
use App\Models\Item;
use App\Models\ItemPhoto;
use Illuminate\Support\Collection;

/**
 * One entry of the catalog (Modules\Catalog\Support\CatalogEntries): equal single pieces, a bulk
 * item or a box. Its id is the id of the first piece.
 */
class CatalogEntry
{
    /**
     * @param  Collection<int, Item>  $pieces  sorted by id, with category and photos loaded
     */
    public function __construct(private readonly Collection $pieces) {}

    public function id(): int
    {
        return $this->first()->id;
    }

    public function first(): Item
    {
        return $this->pieces->first();
    }

    /**
     * @return Collection<int, Item>
     */
    public function pieces(): Collection
    {
        return $this->pieces;
    }

    public function name(): string
    {
        return $this->first()->name;
    }

    /**
     * "single" (equal pieces), "bulk" or "box".
     */
    public function kind(): string
    {
        return match (true) {
            $this->first()->is_container => 'box',
            $this->first()->kind === ItemKind::Bulk => 'bulk',
            default => 'single',
        };
    }

    /**
     * Number of pieces, or the quantity of a bulk item.
     */
    public function total(): int
    {
        return $this->kind() === 'bulk' ? (int) $this->first()->quantity : $this->pieces->count();
    }

    /**
     * Category with its parent, e.g. "Technik › Beamer", null without category.
     */
    public function categoryPath(): ?string
    {
        $category = $this->first()->category;
        if ($category === null) {
            return null;
        }

        return $category->parent ? "{$category->parent->name} › {$category->name}" : $category->name;
    }

    /**
     * The piece whose photos and description the entry shows: the first one with a photo.
     */
    public function shownPiece(): Item
    {
        return $this->pieces->first(fn (Item $piece) => $piece->photos->isNotEmpty()) ?? $this->first();
    }

    public function description(): ?string
    {
        return $this->shownPiece()->description;
    }

    public function photo(): ?ItemPhoto
    {
        return $this->photos()->first();
    }

    /**
     * Photos of the gallery of the shown piece, in their order.
     *
     * @return Collection<int, ItemPhoto>
     */
    public function photos(): Collection
    {
        return $this->shownPiece()->photos->values();
    }
}

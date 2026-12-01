<?php

namespace Modules\Catalog\Support;

use App\Enums\ItemKind;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemPhoto;
use App\Support\Inventory\BoxContents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Modules\Catalog\Enums\Portal;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Support\Availability;

/**
 * Entries of the catalog of a portal ("Arten", documentation/CATALOG.md#arten): equal single items
 * (same name and category) are one entry with their number, a bulk item and a box are one entry
 * each. An entry is known by the id of its first piece. Released items inside a box are entries
 * (or pieces of one) too, the box is never named for them; a box shows its contents on its page if
 * "Inhalt öffentlich" is on. Single items that are missing ("vermisst") are left out.
 *
 * What is free always comes from Modules\Loans\Support\Availability, never from a query of its
 * own, so the catalog and the loans agree.
 */
class CatalogEntries
{
    /**
     * Entries per page of the catalog.
     *
     * @var int
     */
    public const PER_PAGE = 24;

    /**
     * Minutes a signed photo link holds.
     *
     * @var int
     */
    private const PHOTO_LINK_MINUTES = 60;

    /**
     * Seconds the free numbers of a page are kept.
     *
     * @var int
     */
    private const FREE_CACHE_SECONDS = 60;

    public function __construct(private readonly Availability $availability) {}

    /**
     * Items a portal shows: released for it, not retired, not damaged, not missing.
     *
     * @return Builder<Item>
     */
    public function items(Portal $portal): Builder
    {
        return Item::query()->active()
            ->whereNotIn('id', LoanItem::query()->stillMissing()->whereNotNull('missing_item_id')->select('missing_item_id'))
            ->where(fn (Builder $query) => collect($portal->releaseColumns())->each(fn (string $column) => $query->orWhere($column, true)))
            ->whereHas('condition', fn (Builder $query) => $query->where('is_defect', false));
    }

    /**
     * All entries of a portal, sorted by category and name, optionally searched by name and
     * filtered by a category (with its sub categories).
     *
     * @return Collection<int, CatalogEntry>
     */
    public function all(Portal $portal, ?string $search = null, ?int $categoryId = null): Collection
    {
        $items = $this->items($portal)
            ->when(filled($search), fn (Builder $query) => $query->whereLike('name', '%'.trim((string) $search).'%'))
            ->when($categoryId, fn (Builder $query) => $query->whereIn('category_id', Category::where('parent_id', $categoryId)->pluck('id')->push($categoryId)))
            ->with(['category.parent', 'photos'])
            ->orderBy('id')
            ->get();

        return $items
            ->groupBy(fn (Item $item) => $this->groupKey($item))
            ->map(fn (Collection $pieces) => new CatalogEntry($pieces->values()))
            ->sortBy(fn (CatalogEntry $entry) => [$entry->categoryPath() ?? "\u{10FFFF}", mb_strtolower($entry->name())])
            ->values();
    }

    /**
     * The entry with the given id (its first piece), null if the portal does not show it. A later
     * piece, or a piece that left the portal, finds its entry with entryWith().
     */
    public function find(Portal $portal, int $id): ?CatalogEntry
    {
        $entry = $this->entryWith($portal, $id);

        // the id of an entry is its first piece; a later piece is not an entry of its own
        return $entry?->id() === $id ? $entry : null;
    }

    /**
     * The entry an item belongs to, whichever of its pieces it is (e.g. the stored item of a
     * request after the first piece broke), null if the portal does not show it.
     */
    public function entryWith(Portal $portal, int $itemId): ?CatalogEntry
    {
        // the item itself may be gone from the portal (broken, no longer released), its kind not
        $item = Item::find($itemId);
        if ($item === null) {
            return null;
        }
        if (! $this->isGrouped($item)) {
            $shown = $this->items($portal)->with(['category.parent', 'photos'])->find($itemId);

            return $shown ? new CatalogEntry(collect([$shown])) : null;
        }

        // the same key as all(), compared in PHP: SQL collations differ from mb_strtolower
        $pieces = $this->items($portal)->with(['category.parent', 'photos'])
            ->where('kind', ItemKind::Single)->where('is_container', false)
            ->where('category_id', $item->category_id)
            ->orderBy('id')->get()
            ->filter(fn (Item $piece) => $this->groupKey($piece) === $this->groupKey($item))
            ->values();

        return $pieces->isEmpty() ? null : new CatalogEntry($pieces);
    }

    /**
     * How much of each entry is free in the time, by entry id: pieces without conflict, or the free
     * quantity of a bulk item. Kept for a minute per portal and time.
     *
     * @param  Collection<int, CatalogEntry>  $entries
     * @return array<int, int>
     */
    public function free(Portal $portal, Collection $entries, Carbon $from, Carbon $to): array
    {
        $key = 'catalog.free.'.$portal->value.'.'.$from->getTimestamp().'.'.$to->getTimestamp().'.'.md5($entries->map->id()->implode(','));

        return Cache::remember($key, self::FREE_CACHE_SECONDS, fn () => $entries
            ->mapWithKeys(fn (CatalogEntry $entry) => [$entry->id() => $this->freeOf($entry, $from, $to)])
            ->all());
    }

    /**
     * How much of an entry is free in the time.
     */
    public function freeOf(CatalogEntry $entry, Carbon $from, Carbon $to): int
    {
        return $this->freePieces($entry, $from, $to)['free'];
    }

    /**
     * What of an entry is free in the time: the free quantity and the ids of the free pieces. A box
     * of which something is out stays free (the rest of it can be lent, SelectionCheck notes it).
     *
     * @return array{free: int, pieces: list<int>}
     */
    public function freePieces(CatalogEntry $entry, Carbon $from, Carbon $to): array
    {
        if ($entry->kind() === 'bulk') {
            $check = $this->availability->check($entry->first(), 1, $from, $to);
            $free = $check['problem'] === null ? (int) $check['free'] : 0;

            return ['free' => $free, 'pieces' => $free > 0 ? [$entry->id()] : []];
        }

        $free = $entry->pieces()->filter(function (Item $piece) use ($from, $to) {
            $check = $this->availability->check($piece, 1, $from, $to);

            return ! $check['blocked'];
        })->pluck('id')->values()->all();

        return ['free' => count($free), 'pieces' => $free];
    }

    /**
     * Fields of an entry for guests: no numbers, places, conditions, notes or loans.
     *
     * @return array{id: int, name: string, kind: string, category: string|null, category_id: int|null, description: string|null, unit: string|null, total: int, photo: string|null}
     */
    public function fields(CatalogEntry $entry): array
    {
        return [
            'id' => $entry->id(),
            'name' => $entry->name(),
            'kind' => $entry->kind(),
            'category' => $entry->categoryPath(),
            'category_id' => $entry->first()->category_id,
            'description' => $entry->description(),
            'unit' => $entry->kind() === 'bulk' ? $entry->first()->unit : null,
            'total' => $entry->total(),
            'photo' => $this->photoUrl($entry->photo(), thumb: true),
        ];
    }

    /**
     * Signed links of the photos of an entry (of the piece that has photos), largest first.
     *
     * @return list<string>
     */
    public function photoUrls(CatalogEntry $entry): array
    {
        return $entry->photos()->map(fn (ItemPhoto $photo) => (string) $this->photoUrl($photo))->values()->all();
    }

    /**
     * Signed link of a photo or of its preview, null without photo.
     */
    public function photoUrl(?ItemPhoto $photo, bool $thumb = false): ?string
    {
        return $photo
            ? URL::temporarySignedRoute('catalog.photo', now()->addMinutes(self::PHOTO_LINK_MINUTES), $thumb ? [$photo, 'thumb' => 1] : [$photo], absolute: false)
            : null;
    }

    /**
     * Contents of a box for guests, also of the boxes inside it, to look at and to choose parts
     * from: id, name, kind, quantity (of a bulk item: the pieces in this box) and the components
     * ("Bestandteile", they always come along). Damaged and missing items are left out.
     *
     * @return list<array{id: int, name: string, kind: string, quantity: int, unit: string|null, components: list<string>, contents: list<mixed>}>
     */
    public function contentsOf(Item $box, int $depth = 0): array
    {
        if ($depth > 5) {
            return [];
        }
        $missing = LoanItem::query()->stillMissing()->whereNotNull('missing_item_id')->pluck('missing_item_id')->all();

        return BoxContents::of($box, ['condition', 'components'])
            ->filter(fn (array $entry) => $entry['quantity'] > 0 && ! $entry['item']->condition?->is_defect && ! in_array($entry['item']->id, $missing, true))
            ->map(fn (array $entry) => [
                'id' => $entry['item']->id,
                'name' => $entry['item']->name,
                'kind' => $entry['stock'] ? 'bulk' : ($entry['item']->is_container ? 'box' : 'single'),
                'quantity' => (int) $entry['quantity'],
                'unit' => $entry['item']->isBulk() ? $entry['item']->unit : null,
                'components' => $entry['item']->components->map(fn ($component) => "{$component->quantity} × {$component->name}")->all(),
                'contents' => $entry['item']->is_container && $entry['stock'] === null ? $this->contentsOf($entry['item'], $depth + 1) : [],
            ])->values()->all();
    }

    /**
     * A part of a box of the portal that guests may choose on its own: the box is an entry with
     * "Inhalt öffentlich", the item lies in it (also in a box inside it), is not damaged or
     * missing. Null otherwise. "quantity" is what lies in the box (of a bulk item its pieces).
     *
     * @return array{item: Item, box: CatalogEntry, quantity: int}|null
     */
    public function partOf(Portal $portal, int $boxId, int $itemId): ?array
    {
        $box = $this->find($portal, $boxId);
        if ($box === null || $box->kind() !== 'box' || ! $box->first()->public_contents) {
            return null;
        }
        $found = $this->findIn($this->contentsOf($box->first()), $itemId);
        $item = $found ? Item::find($itemId) : null;

        return $item ? ['item' => $item, 'box' => $box, 'quantity' => $found['quantity']] : null;
    }

    /**
     * An item in a list of contents, also in boxes inside it.
     *
     * @param  list<array{id: int, quantity: int, contents: list<mixed>}>  $contents
     * @return array{id: int, quantity: int}|null
     */
    private function findIn(array $contents, int $itemId): ?array
    {
        foreach ($contents as $content) {
            if ($content['id'] === $itemId) {
                return $content;
            }
            if ($found = $this->findIn($content['contents'], $itemId)) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Key of the entry of an item: equal single pieces (name without case, category) share it.
     */
    private function groupKey(Item $item): string
    {
        return $this->isGrouped($item) ? 'kind:'.mb_strtolower(trim($item->name)).'|'.$item->category_id : "item:{$item->id}";
    }

    /**
     * Check if an item is grouped with equal pieces: single items that are not boxes.
     */
    private function isGrouped(Item $item): bool
    {
        return $item->kind === ItemKind::Single && ! $item->is_container;
    }
}

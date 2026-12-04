<?php

namespace App\Actions\Inventory;

use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemStock;
use App\Models\Location;
use App\Models\User;
use App\Support\Inventory\BoxContents;
use App\Support\Inventory\ItemComponents;
use App\Support\Inventory\ItemNames;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Duplicate a single item or a box with its contents (documentation/INVENTORY.md#duplizieren).
 *
 * Every copy gets a new number and no label yet. Single items and boxes in the contents are
 * created anew inside the copy and keep their names; bulk items stay the same item, the copy gets
 * their pieces out of "Eingang". With too few pieces there, nothing happens unless the caller
 * confirms ($short): then the copy gets what is there and a target quantity ("Sollmenge"), so
 * "Mangel" and "Auffüllen" show what is missing. The condition history is not copied.
 *
 * All or nothing: one transaction for the whole run. Photos are copied only after the commit
 * (copyPhotos()), so a run that fails leaves no files behind and the lock on the item numbers is
 * held only as long as the rows take.
 */
class DuplicateItem
{
    /**
     * Most copies of one item at once.
     */
    public const MAX_COPIES = 50;

    /**
     * Most new items of one run, contents included; bulk items do not count.
     */
    public const MAX_ITEMS = 200;

    /**
     * Data that can be taken over, each with a tick in the dialog.
     */
    public const TAKE = ['place', 'home', 'category', 'description', 'notes', 'label_hint', 'ean', 'photos', 'components', 'catalog'];

    /**
     * Photos still to copy in the current run: source item and its copy.
     *
     * @var list<array{0: Item, 1: Item}>
     */
    private array $photos = [];

    public function __construct(private readonly CreateItem $createItem, private readonly StockBook $stock, private readonly ModuleRegistry $modules) {}

    /**
     * What a run would do: how many items it creates and which bulk items lack pieces in "Eingang".
     *
     * @param  list<string>|null  $contents  keys of the chosen contents (BoxContents::fields()), null for all
     * @return array{items: int, short: list<array{id: int, number: string, name: string, unit: string|null, needed: int, incoming: int}>}
     */
    public function plan(Item $original, int $copies, ?array $contents): array
    {
        $pieces = 1;
        $needed = [];
        $this->walk($original, $contents, function (array $entry) use (&$pieces, &$needed) {
            if ($entry['stock'] === null) {
                $pieces++;

                return;
            }
            $needed[$entry['item']->id] = ($needed[$entry['item']->id] ?? 0) + $entry['quantity'];
        });

        $short = [];
        if ($needed !== []) {
            $incoming = ItemStock::query()->whereIn('item_id', array_keys($needed))->where('place_key', ItemStock::INCOMING)->pluck('quantity', 'item_id');
            foreach (Item::whereKey(array_keys($needed))->orderBy('name')->get() as $item) {
                $total = $needed[$item->id] * $copies;
                if ($total > (int) ($incoming[$item->id] ?? 0)) {
                    $short[] = [...$item->only(['id', 'number', 'name', 'unit']), 'needed' => $total, 'incoming' => (int) ($incoming[$item->id] ?? 0)];
                }
            }
        }

        return ['items' => $pieces * $copies, 'short' => $short];
    }

    /**
     * Make the copies.
     *
     * @param  array<string, bool>  $take  data to take over, keys of self::TAKE
     * @param  list<string>|null  $contents  keys of the chosen contents, null for all
     * @param  bool  $numberNames  number the names ("Rechner 1", "Rechner 2", …, see ItemNames)
     * @param  bool  $short  confirmed: create even if "Eingang" lacks pieces
     * @return array{renamed: string|null, items: list<Item>, short: list<string>, photos: list<array{0: Item, 1: Item}>} the original's new name, all new items (copies first), names of bulk items that lacked pieces, photos to copy after the commit (copyPhotos())
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Item $original, int $copies, ItemCondition $condition, array $take, ?array $contents, bool $numberNames, bool $short = false): array
    {
        if ($original->isBulk()) {
            throw ValidationException::withMessages(['item' => 'Mengenartikel lassen sich nicht duplizieren. Neue Stücke kommen über den Wareneingang.']);
        }
        if ($original->isRetired()) {
            throw ValidationException::withMessages(['item' => "{$original->number} ist ausgemustert."]);
        }
        if ($copies < 1 || $copies > self::MAX_COPIES) {
            throw ValidationException::withMessages(['copies' => 'Es gehen 1 bis '.self::MAX_COPIES.' Kopien auf einmal.']);
        }

        // the names are taken while the stem is locked, until the run is committed (ItemNames::locked)
        $run = fn () => DB::transaction(function () use ($actor, $original, $copies, $condition, $take, $contents, $numberNames, $short) {
            $original = Item::query()->lockForUpdate()->findOrFail($original->id);
            if ($original->isRetired()) {
                throw ValidationException::withMessages(['item' => "{$original->number} ist ausgemustert."]);
            }
            $plan = $this->plan($original, $copies, $contents);
            if ($plan['items'] > self::MAX_ITEMS) {
                throw ValidationException::withMessages(['copies' => "Das wären {$plan['items']} neue Gegenstände, höchstens ".self::MAX_ITEMS.' gehen auf einmal.']);
            }
            if ($plan['short'] !== [] && ! $short) {
                throw ValidationException::withMessages(['short' => 'Im Eingang liegt nicht genug: '.implode(', ', array_map(
                    fn (array $item) => "{$item['name']} braucht {$item['needed']}, da sind {$item['incoming']}",
                    $plan['short'],
                )).'.']);
            }

            $names = $numberNames ? ItemNames::forDuplicates($original, $copies) : ['original' => null, 'copies' => array_fill(0, $copies, $original->name)];
            if ($names['original'] !== null) {
                $original->update(['name' => $names['original']]);
            }

            $this->photos = [];
            $created = [];
            $inside = [];
            $lacking = [];
            foreach ($names['copies'] as $name) {
                $copy = $this->copy($actor, $original, $name, $condition, $take,
                    $take['place'] ?? false ? $original->place() : null,
                    $take['home'] ?? false ? $original->home() : null);
                $created[] = $copy;
                $copied = [$original->id => $copy];
                $homes = [];
                $this->copyContents($actor, $original, $copy, $take, $contents, $inside, $lacking, $copied, $homes);
                $this->pointHomes($copied, $homes);
            }

            return ['renamed' => $names['original'], 'items' => [...$created, ...$inside], 'short' => array_values(array_unique($lacking)), 'photos' => $this->photos];
        });

        return $numberNames ? ItemNames::locked($original->name, $run) : $run();
    }

    /**
     * Copy the photos of a run after its commit. A copy that fails leaves the item without those
     * photos; the storage is not reachable then.
     *
     * @param  list<array{0: Item, 1: Item}>  $photos  from handle()
     * @return int number of items whose photos could not all be copied
     */
    public function copyPhotos(array $photos): int
    {
        $failed = 0;
        foreach ($photos as [$source, $copy]) {
            foreach ($source->photos()->get() as $photo) {
                if ($photo->copyTo($copy) === null) {
                    $failed++;

                    break;
                }
            }
        }

        return $failed;
    }

    /**
     * Message for copies that lack photos, null if all were copied.
     */
    public static function photosMessage(int $failed): ?string
    {
        return $failed === 0 ? null : ($failed === 1 ? 'Bei 1 Kopie' : "Bei {$failed} Kopien").' fehlen Fotos: Der Speicher war nicht erreichbar. Lade sie dort neu hoch.';
    }

    /**
     * Homes that lay in the copied box (on any level) point to the copies of those boxes.
     *
     * @param  array<int, Item>  $copied  copy by id of the original box
     * @param  list<array{0: Item, 1: Item}>  $homes  original item and its copy
     */
    private function pointHomes(array $copied, array $homes): void
    {
        foreach ($homes as [$item, $piece]) {
            if ($item->home_container_id !== null && isset($copied[$item->home_container_id])) {
                $piece->setHome($copied[$item->home_container_id]);
                $piece->save();
            }
        }
    }

    /**
     * Copy the contents of a box into its copy, boxes in it with their contents.
     *
     * @param  array<string, bool>  $take
     * @param  list<string>|null  $contents
     * @param  list<Item>  $created
     * @param  list<string>  $lacking
     * @param  array<int, Item>  $copied  copy by id of the original box, for the homes
     * @param  list<array{0: Item, 1: Item}>  $homes  original item and its copy, for the homes
     */
    private function copyContents(User $actor, Item $box, Item $copy, array $take, ?array $contents, array &$created, array &$lacking, array &$copied, array &$homes, int $depth = 0): void
    {
        // the limit only protects against broken data, boxes are never nested this deep
        if (! $box->is_container || $depth > 20) {
            return;
        }

        foreach ($this->chosen($box, $contents) as $entry) {
            $item = $entry['item'];
            if ($entry['stock'] !== null) {
                $this->copyStock($actor, $item, $entry['stock'], $copy, $lacking);

                continue;
            }

            // a home in the copied box (on any level) points to its copy, set by pointHomes() once
            // all boxes are copied; other homes only if taken over
            $home = $item->home_container_id === $box->id ? $copy : (($take['home'] ?? false) ? $item->home() : null);
            $piece = $this->copy($actor, $item, $item->name, $item->condition, $take, $copy, $home);
            $created[] = $piece;
            $copied[$item->id] = $piece;
            $homes[] = [$item, $piece];
            $this->copyContents($actor, $item, $piece, $take, $contents, $created, $lacking, $copied, $homes, $depth + 1);
        }
    }

    /**
     * Pieces of a bulk item for the copy: out of "Eingang" as far as there are some, the target
     * quantity of the original place; with too few pieces at least the quantity of the original.
     *
     * @param  list<string>  $lacking
     */
    private function copyStock(User $actor, Item $item, ItemStock $source, Item $copy, array &$lacking): void
    {
        $wanted = $source->quantity;
        // item first, then its row, in the order of StockBook: the latest pieces, no deadlock
        Item::query()->lockForUpdate()->findOrFail($item->id);
        $incoming = ItemStock::for($item, null, lock: true)->quantity;
        $moved = min($wanted, $incoming);
        if ($moved > 0) {
            $this->stock->transfer($actor, $item, null, $copy, $moved, "Kopie von {$source->container?->number}");
        }

        $target = $source->target_quantity;
        if ($moved < $wanted) {
            $lacking[] = $item->name;
            $target = max($target ?? 0, $wanted);
        }
        if ($target !== null) {
            $this->stock->setTarget($item, $copy, $target);
        }
    }

    /**
     * Create one copy of an item.
     *
     * @param  array<string, bool>  $take
     */
    private function copy(User $actor, Item $source, string $name, ItemCondition $condition, array $take, Location|Item|null $place, Location|Item|null $home): Item
    {
        $with = fn (string $key) => $take[$key] ?? false;
        $data = [
            ...$source->only(['unit', 'is_container', 'public_contents']),
            'name' => $name,
            'kind' => $source->kind->value,
            'description' => $with('description') ? $source->description : null,
            'category_id' => $with('category') ? $source->category_id : null,
            'notes' => $with('notes') ? $source->notes : null,
            'label_hint' => $with('label_hint') ? $source->label_hint : null,
            'ean' => $with('ean') ? $source->ean : null,
            // the release only counts while the catalog is on; without it the copies stay unreleased
            'catalog_public' => $with('catalog') && $this->modules->isActive('catalog') && $source->catalog_public,
            'catalog_councils' => $with('catalog') && $this->modules->isActive('catalog') && $source->catalog_councils,
            // a first list counts as checked complete (ItemComponents::sync)
            'components' => $with('components') && ItemComponents::allowed($source)
                ? $source->components()->get(['name', 'quantity'])->map(fn ($component) => $component->only(['name', 'quantity']))->all()
                : null,
        ];

        $item = $this->createItem->handle($actor, $data, $condition, $place, $home, note: "Kopie von {$source->number}");
        if ($with('photos')) {
            $this->photos[] = [$source, $item];
        }

        return $item;
    }

    /**
     * Go through the chosen contents of a box, boxes in it included.
     *
     * @param  list<string>|null  $contents
     * @param  callable(array{item: Item, quantity: int, stock: ItemStock|null}): void  $visit
     */
    private function walk(Item $box, ?array $contents, callable $visit, int $depth = 0): void
    {
        if (! $box->is_container || $depth > 20) {
            return;
        }
        foreach ($this->chosen($box, $contents) as $entry) {
            $visit($entry);
            if ($entry['stock'] === null) {
                $this->walk($entry['item'], $contents, $visit, $depth + 1);
            }
        }
    }

    /**
     * Entries of a box that are chosen; a box left out takes its contents with it.
     *
     * @param  list<string>|null  $contents
     * @return list<array{item: Item, quantity: int, stock: ItemStock|null}>
     */
    private function chosen(Item $box, ?array $contents): array
    {
        return BoxContents::of($box, ['condition'])
            ->filter(fn (array $entry) => $contents === null || in_array(BoxContents::fields($entry)['key'], $contents, true))
            ->values()->all();
    }
}

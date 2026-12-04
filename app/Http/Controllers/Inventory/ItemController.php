<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\ChangeItemCondition;
use App\Actions\Inventory\CreateItem;
use App\Actions\Inventory\DeleteItem;
use App\Actions\Inventory\MoveItem;
use App\Actions\Inventory\RetireItem;
use App\Actions\Inventory\UpdateItem;
use App\Enums\ItemKind;
use App\Enums\LabelStatus;
use App\Enums\LocationType;
use App\Enums\MovementType;
use App\Enums\RetireReason;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemConditionChange;
use App\Models\ItemMovement;
use App\Models\ItemPhoto;
use App\Models\ItemStock;
use App\Models\ItemUnit;
use App\Models\Location;
use App\Models\ReservedNumber;
use App\Support\Extensions\ItemExtensions;
use App\Support\Extensions\ItemFilterProvider;
use App\Support\Inventory\BoxContents;
use App\Support\Inventory\CodeLookup;
use App\Support\Inventory\ItemComponents;
use App\Support\Inventory\ItemInput;
use App\Support\Labels\ShortLink;
use App\Support\Surface;
use App\Support\Table\ItemsTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Items: list, detail, create, edit, condition, retire, delete.
 */
class ItemController extends Controller
{
    public function __construct(private readonly CodeLookup $codes, private readonly ItemExtensions $extensions, private readonly ItemInput $input) {}

    /**
     * Display all items.
     */
    public function index(Request $request): Response|JsonResponse
    {
        return $this->list($request, false);
    }

    /**
     * Display the items without place or away from their home.
     */
    public function misplaced(Request $request): Response|JsonResponse
    {
        return $this->list($request, true);
    }

    /**
     * Display the form for a new item. With "number", the item gets the number of a stock label.
     */
    public function create(Request $request): Response
    {
        return $this->form(null, $request->query('place'), ReservedNumber::findOpen((string) $request->query('number')));
    }

    /**
     * Create an item.
     */
    public function store(Request $request, CreateItem $createItem): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->input->createRules(),
            'reserved_number' => ['nullable', 'string', 'max:30'],
        ]);

        $reserved = null;
        if (! empty($validated['reserved_number'])) {
            $reserved = ReservedNumber::findOpen($validated['reserved_number'])
                ?? throw ValidationException::withMessages(['reserved_number' => "Die Nummer {$validated['reserved_number']} ist nicht reserviert."]);
        }

        $item = $createItem->handle(
            $request->user(),
            $this->input->data($validated),
            ItemCondition::findOrFail($validated['condition_id']),
            $this->input->place($validated['place_code'] ?? null, 'place_code'),
            $this->input->place($validated['home_code'] ?? null, 'home_code'),
            $request->file('photos', []),
            $reserved,
        );

        return to_route('inventory.items.show', $item)->with('success', "{$item->number} wurde angelegt.");
    }

    /**
     * Display an item with its place, contents, photos and history.
     */
    public function show(Request $request, Item $item): Response
    {
        $item->load(['category.parent', 'condition', 'location', 'container', 'homeLocation', 'homeContainer', 'photos', 'stocks.location', 'stocks.container']);

        return Inertia::render('Inventory/Items/Show', [
            'item' => [
                ...$item->only(['id', 'number', 'name', 'description', 'quantity', 'unit', 'is_container', 'public_contents', 'catalog_public', 'catalog_councils', 'notes', 'retired_note', 'label_hint', 'ean']),
                // pieces of a bulk item that are there ("vorhanden"), without those lent or missing
                'quantity_here' => $item->kind === ItemKind::Bulk ? $this->extensions->quantityHere($item) : null,
                'label_printed_at' => $item->label_printed_at?->toIso8601String(),
                'no_label' => $item->no_label,
                'kind' => $item->kind->value,
                'kind_label' => $item->kind->label(),
                'condition_id' => $item->condition_id,
                'condition' => $item->condition->name,
                'condition_is_defect' => $item->condition->is_defect,
                'category' => $item->category?->fullName(),
                'place' => Item::placeSummary($item->place()),
                'home' => Item::placeSummary($item->home()),
                'location' => Item::placeSummary($item->container ? $item->effectiveLocation() : null),
                'away_from_home' => $item->isAwayFromHome(),
                // bulk item: its places ("Bestand"), "Eingang" first; the rest of its quantity is away
                'stocks' => $item->isBulk() ? $this->stocksOf($item) : [],
                'away_quantity' => $item->isBulk() ? $this->extensions->awayQuantity($item) : 0,
                // bulk item: how much left the inventory so far, used up and retired
                'consumed_total' => $item->isBulk() ? (int) $item->movements()->where('type', MovementType::Consume)->sum('quantity') : 0,
                'retired_total' => $item->isBulk() ? (int) $item->movements()->where('type', MovementType::Retire)->sum('quantity') : 0,
                'min_quantity' => $item->min_quantity,
                // components ("Bestandteile"): the list, complete or not
                'components' => ItemComponents::summary($item),
                'components_complete' => ItemComponents::complete($item),
                'components_checked_at' => $item->components_checked_at?->toIso8601String(),
                'retired_at' => $item->retired_at?->toIso8601String(),
                'retired_reason' => $item->retired_reason?->label(),
                'photos' => $item->photos->map(fn (ItemPhoto $photo) => ['id' => $photo->id, 'url' => $photo->url(), 'credit' => $photo->credit()]),
                'contents' => $item->is_container ? $this->contentsTree($item) : [],
                'merged_into' => Item::placeSummary($item->merged_into_id ? Item::find($item->merged_into_id) : null),
            ],
            // notices and tabs of modules, e.g. "ausgegeben an … bis …" and the tab "Verleih"
            'notices' => $this->extensions->notices(collect([$item]), $request->user())[$item->id] ?? [],
            'tabs' => $this->extensions->tabsFor($request->user()),
            'history' => fn () => $this->history($item),
            'conditions' => ItemCondition::options(),
            // "verbraucht" has its own action for consumables
            'retireReasons' => RetireReason::choices(),
            'consumable' => $item->kind === ItemKind::Bulk && ItemUnit::isConsumable($item->unit),
            'maxPhotos' => ItemPhoto::MAX_PER_ITEM,
        ]);
    }

    /**
     * Display the form of an item.
     */
    public function edit(Item $item): Response
    {
        return $this->form($item, null);
    }

    /**
     * Change an item.
     */
    public function update(Request $request, Item $item, UpdateItem $updateItem): RedirectResponse
    {
        $validated = $request->validate($this->input->rules());

        $updateItem->handle($request->user(), $item, $this->input->data($validated), $this->input->place($validated['home_code'] ?? null, 'home_code'));

        return to_route('inventory.items.show', $item)->with('success', "{$item->number} wurde gespeichert.");
    }

    /**
     * Change the condition of an item, with reason and photos.
     */
    public function changeCondition(Request $request, Item $item, ChangeItemCondition $changeCondition): RedirectResponse
    {
        $validated = $request->validate([
            'condition_id' => ['required', 'integer', 'exists:item_conditions,id'],
            'reason' => ['required', 'string', 'max:2000'],
            'photos' => ['array', 'max:'.ItemPhoto::MAX_PER_ITEM],
            'photos.*' => ItemPhotoController::fileRules(),
            'confirmed' => ['boolean'],
        ]);
        $condition = ItemCondition::findOrFail($validated['condition_id']);
        // a defect condition takes the item from its bookings: ask first
        if ($condition->is_defect && ! $item->condition->is_defect) {
            $this->extensions->ensureConfirmed($item, $request->boolean('confirmed'), 'als defekt markieren');
        }

        $changeCondition->handle($request->user(), $item, $condition, $validated['reason'], $request->file('photos', []));

        return back()->with('success', 'Der Zustand wurde geändert.');
    }

    /**
     * Mark an item as "Kein Etikett nötig" or take the mark away (App\Enums\LabelStatus).
     */
    public function noLabel(Request $request, Item $item): RedirectResponse
    {
        $validated = $request->validate(['no_label' => ['required', 'boolean']]);
        $item->update(['no_label' => $validated['no_label']]);

        return back()->with('success', $item->no_label
            ? "{$item->number} braucht kein Etikett."
            : "{$item->number} braucht wieder ein Etikett.");
    }

    /**
     * Put an item back at its home.
     */
    public function returnHome(Request $request, Item $item, MoveItem $moveItem): RedirectResponse
    {
        $home = $item->home();
        if ($home === null) {
            throw ValidationException::withMessages(['target' => "{$item->number} hat keinen Stammplatz."]);
        }

        $moveItem->handle($request->user(), $item, $home);

        return back()->with('success', "{$item->number} liegt wieder an seinem Stammplatz.");
    }

    /**
     * Retire an item.
     */
    public function retire(Request $request, Item $item, RetireItem $retireItem): RedirectResponse
    {
        $validated = $request->validate([
            // "zurückgebucht" is internal; "verbraucht" only for consumables, like consume()
            'reason' => ['required', Rule::in($this->retireReasonsFor($item))],
            'note' => ['nullable', 'string', 'max:2000'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            // bulk item: the place the pieces come from (item_stocks.place_key)
            'from' => ['nullable', 'string', 'max:20'],
            'confirmed' => ['boolean'],
        ]);
        $reason = RetireReason::from($validated['reason']);
        $this->extensions->ensureConfirmed($item, $request->boolean('confirmed'), 'ausbuchen');

        $retireItem->handle($request->user(), $item, $reason, $validated['note'] ?? null, $validated['quantity'] ?? null, $validated['from'] ?? null);

        return back()->with('success', $item->isRetired()
            ? "{$item->number} wurde ausgemustert."
            : "{$validated['quantity']} {$item->unit} von {$item->number} als {$reason->label()} ausgebucht.");
    }

    /**
     * Mark a part of a consumable as used up. Its own action on the item page, so it is quick to
     * reach; only for bulk items whose unit is marked as consumable.
     */
    public function consume(Request $request, Item $item, RetireItem $retireItem): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:2000'],
            // the place the pieces come from (item_stocks.place_key), null for the default
            'from' => ['nullable', 'string', 'max:20'],
        ]);
        if ($item->kind !== ItemKind::Bulk || ! ItemUnit::isConsumable($item->unit)) {
            throw ValidationException::withMessages(['quantity' => "{$item->number} ist kein Verbrauchsmaterial."]);
        }
        $this->extensions->ensureConfirmed($item, $request->boolean('confirmed'), 'als verbraucht ausbuchen');

        $retireItem->handle($request->user(), $item, RetireReason::Consumed, $validated['note'] ?? null, $validated['quantity'], $validated['from'] ?? null);

        return back()->with('success', "{$validated['quantity']} {$item->unit} von {$item->number} als verbraucht ausgebucht.");
    }

    /**
     * Delete an item that was created by mistake.
     */
    public function destroy(Item $item, DeleteItem $deleteItem): RedirectResponse
    {
        $deleteItem->handle($item);

        return to_route('inventory.items.index')->with('success', "{$item->number} wurde gelöscht.");
    }

    /**
     * Find an item or a location by a scanned or typed code (json).
     */
    public function lookup(Request $request): JsonResponse
    {
        $code = (string) $request->query('code');
        $found = $this->codes->find($code);

        if ($found instanceof Item) {
            $found->load(['condition', 'location', 'container', 'photos', 'homeLocation', 'homeContainer', 'stocks.location', 'stocks.container']);

            return response()->json([
                'type' => 'item',
                ...$found->only(['id', 'number', 'name', 'quantity', 'unit', 'is_container']),
                'quantity_here' => $found->kind === ItemKind::Bulk ? $this->extensions->quantityHere($found) : null,
                'kind' => $found->kind->value,
                'retired' => $found->isRetired(),
                'place' => Item::placeSummary($found->place()),
                'home' => Item::placeSummary($found->home()),
                'condition_id' => $found->condition_id,
                'condition' => $found->condition->name,
                'condition_is_defect' => $found->condition->is_defect,
                'photo_url' => ($photo = $found->photos->first()) ? Surface::route('inventory.photos.show', [$photo, 'thumb' => 1]) : null,
                'contents_count' => $found->is_container ? BoxContents::count($found) : 0,
                'consumable' => $found->kind === ItemKind::Bulk && ItemUnit::isConsumable($found->unit),
                'stocks' => $found->isBulk() ? $this->stocksOf($found) : [],
                'href' => Surface::link('inventory.items.show', $found),
                'notices' => $this->extensions->notices(collect([$found]), $request->user())[$found->id] ?? [],
            ]);
        }

        if ($found instanceof Location) {
            return response()->json([
                ...$found->summary(),
                // the type of the location is "location_type", "type" tells item from location
                'type' => 'location',
                'location_type' => $found->type->value,
                'items_count' => $found->items()->active()->count(),
                'href' => Surface::link('inventory.locations.show', $found),
            ]);
        }

        // number of a stock label without item yet
        if ($reserved = ReservedNumber::findOpen(ShortLink::codeOf($code))) {
            return response()->json([
                'type' => 'reserved',
                'number' => $reserved->number,
                'message' => "{$reserved->number} ist für ein Etikett auf Vorrat reserviert, es gibt noch keinen Gegenstand dazu.",
                'href' => Surface::link('inventory.items.create', ['number' => $reserved->number]),
            ]);
        }

        return response()->json(['message' => $this->codes->notFoundMessage($code)], 404);
    }

    /**
     * Search places for a place field: locations and boxes (json).
     */
    public function places(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search'));
        if ($search === '') {
            return response()->json([]);
        }

        // items never lie directly at an address
        $locations = Location::whereNotIn('type', [LocationType::Address, LocationType::Building])
            ->where(fn ($query) => $query->whereLike('full_code', "%{$search}%")->orWhereLike('name', "%{$search}%"))
            ->orderBy('full_code')->limit(8)->get();
        $boxes = Item::active()->where('is_container', true)
            ->where(fn ($query) => $query->whereLike('number', "%{$search}%")->orWhereLike('name', "%{$search}%"))
            ->orderBy('name')->limit(8)->get();

        return response()->json([
            ...$locations->map(fn (Location $location) => Item::placeSummary($location)),
            ...$boxes->map(fn (Item $box) => Item::placeSummary($box)),
        ]);
    }

    /**
     * Active items directly in a box, for the grouped item list (json, at most
     * ItemsTable::CONTENTS_LIMIT rows and the number of the others).
     */
    public function contents(Request $request, Item $item): JsonResponse
    {
        abort_unless($item->is_container, 404);

        return response()->json(ItemsTable::contents($item, $request->user()));
    }

    /**
     * Numbers for the dashboard tile (json).
     */
    public function stats(): JsonResponse
    {
        $incoming = ItemStock::query()->where('place_key', ItemStock::INCOMING)->where('quantity', '>', 0)
            ->whereHas('item', fn ($query) => $query->whereNull('retired_at'));

        return response()->json([
            'items' => Item::active()->count(),
            'misplaced' => $this->extensions->misplaced()->count(),
            // "Im Eingang: 12 Stück in 3 Artikeln"
            'incoming' => ['pieces' => (int) (clone $incoming)->sum('quantity'), 'items' => $incoming->count()],
            // bulk items below their minimum stock or with a place below its target
            'short' => Item::short()->count(),
        ]);
    }

    /**
     * Values of the reasons an item can be retired with.
     *
     * @return list<string>
     */
    private function retireReasonsFor(Item $item): array
    {
        $reasons = array_column(RetireReason::choices(), 'value');
        if ($item->kind === ItemKind::Bulk && ItemUnit::isConsumable($item->unit)) {
            $reasons[] = RetireReason::Consumed->value;
        }

        return $reasons;
    }

    /**
     * Item list, also as live update.
     */
    private function list(Request $request, bool $onlyMisplaced): Response|JsonResponse
    {
        $table = new ItemsTable($request, $onlyMisplaced);
        $items = app(ItemExtensions::class);
        if ($table->wantsChanges()) {
            return $table->changesResponse();
        }

        return Inertia::render('Inventory/Items/Index', [
            'items' => $table->scroll(),
            'misplaced' => $onlyMisplaced,
            // number of hits with search and filters, also on every reload of the list
            'total' => fn () => $table->total(),
            'categories' => Category::options(),
            'conditions' => ItemCondition::options(),
            'retireReasons' => RetireReason::choices(),
            'labelStatuses' => LabelStatus::options(),
            // filter "Ort": every location by its code
            'locations' => Location::naturally(Location::all())->map(fn (Location $location) => ['value' => $location->id, 'label' => trim("{$location->full_code} {$location->name}")])->values()->all(),
            // filters of modules, e.g. "Verleih"
            'moduleFilters' => array_map(fn (ItemFilterProvider $filter) => ['key' => $filter->key(), 'label' => $filter->label(), 'options' => $filter->options()], $items->filters()),
            'filters' => [
                ...$request->only($table->filterKeys()),
                'label' => $request->boolean('unlabeled') ? LabelStatus::Missing->value : $request->query('label'),
                // the older "short=1" is the filter "stock" now
                'stock' => $request->boolean('short') ? 'short' : $request->query('stock'),
            ],
        ]);
    }

    /**
     * Form for a new item (with an optional place code) or an existing one.
     */
    private function form(?Item $item, ?string $placeCode, ?ReservedNumber $reserved = null): Response
    {
        $item?->load(['homeLocation', 'homeContainer']);

        return Inertia::render('Inventory/Items/Form', [
            'item' => $item ? [
                ...$item->only(['id', 'number', 'name', 'description', 'category_id', 'quantity', 'min_quantity', 'unit', 'is_container', 'public_contents', 'catalog_public', 'catalog_councils', 'notes', 'label_hint', 'ean', 'no_label']),
                'kind' => $item->kind->value,
                'home' => Item::placeSummary($item->home()),
                'components' => $item->components()->get(['name', 'quantity'])->map(fn ($component) => $component->only(['name', 'quantity']))->values(),
            ] : null,
            'place' => $placeCode ? Item::placeSummary($this->codes->findPlace($placeCode)) : null,
            'reservedNumber' => $reserved?->number,
            'categories' => Category::options(),
            'kinds' => ItemKind::options(),
            'units' => ItemUnit::options(),
            // units whose bulk items are sets with components
            'componentUnits' => ItemUnit::withComponents(),
            'maxPhotos' => ItemPhoto::MAX_PER_ITEM,
            'conditions' => ItemCondition::options(),
        ]);
    }

    /**
     * Contents of a box as tree, boxes in boxes included.
     *
     * @return list<array<string, mixed>>
     */
    private function contentsTree(Item $box, int $depth = 0): array
    {
        // the limit only protects against broken data, boxes are never nested this deep
        if ($depth > 20) {
            return [];
        }

        return BoxContents::of($box, ['photos'])->map(fn (array $entry) => [
            ...BoxContents::fields($entry),
            'photo_url' => $entry['item']->photos->first()?->thumbUrl(),
            'contents' => $entry['stock'] === null && $entry['item']->is_container ? $this->contentsTree($entry['item'], $depth + 1) : [],
        ])->all();
    }

    /**
     * Places of a bulk item for the frontend, "Eingang" first, then by code.
     *
     * @return list<array<string, mixed>>
     */
    private function stocksOf(Item $item): array
    {
        return $item->stocks
            ->sortBy(fn (ItemStock $stock) => $stock->place_key === ItemStock::INCOMING ? '' : (Item::placeSummary($stock->place())['code'] ?? ''), SORT_NATURAL)
            ->map(fn (ItemStock $stock) => $stock->summary())
            ->values()->all();
    }

    /**
     * Movements and condition changes of an item, newest first.
     *
     * @return list<array<string, mixed>>
     */
    private function history(Item $item): array
    {
        $movements = $item->movements()->with(['user', 'fromLocation', 'fromContainer', 'toLocation', 'toContainer'])->limit(100)->get();
        // a box: also what happened to the pieces of bulk items in it (packed, taken out, counted,
        // used up), with the name of the item
        if ($item->is_container) {
            $movements = $movements->concat(ItemMovement::query()
                ->where('item_id', '!=', $item->id)
                ->where(fn ($query) => $query->where('from_container_id', $item->id)->orWhere('to_container_id', $item->id))
                ->whereHas('item', fn ($query) => $query->where('kind', ItemKind::Bulk))
                ->with(['item', 'user', 'fromLocation', 'fromContainer', 'toLocation', 'toContainer'])
                ->latest('id')->limit(100)->get());
        }
        $movements = $movements->map(function (ItemMovement $movement) use ($item) {
            $other = $movement->item_id !== $item->id ? $movement->item : null;

            return [
                'key' => "movement-{$movement->id}",
                'at' => $movement->created_at->toIso8601String(),
                'title' => ucfirst($movement->type->label()).($other ? " · {$other->name} {$other->number}" : ''),
                'from' => Item::placeSummary($movement->fromLocation ?? $movement->fromContainer),
                'to' => Item::placeSummary($movement->toLocation ?? $movement->toContainer),
                'quantity' => ($other ?? $item)->kind === ItemKind::Bulk ? $movement->quantity : null,
                'unit' => ($other ?? $item)->unit,
                'text' => $movement->note,
                'user' => $movement->user?->name,
                'photos' => [],
                'delete_url' => route('inventory.items.movements.destroy', [$other ?? $item, $movement], absolute: false),
            ];
        });

        $changes = $item->conditionChanges()->with(['user', 'photos'])->limit(100)->get()
            ->map(fn (ItemConditionChange $change) => [
                'key' => "condition-{$change->id}",
                'at' => $change->created_at->toIso8601String(),
                'title' => "Zustand {$change->from_condition} → {$change->to_condition}",
                'from' => null,
                'to' => null,
                'quantity' => null,
                'text' => $change->reason,
                'user' => $change->user?->name,
                'photos' => $change->photos->map(fn (ItemPhoto $photo) => ['id' => $photo->id, 'url' => $photo->url()]),
                'delete_url' => route('inventory.items.condition-changes.destroy', [$item, $change], absolute: false),
            ]);

        return $movements->concat($changes)->sortByDesc('at')->values()->all();
    }
}

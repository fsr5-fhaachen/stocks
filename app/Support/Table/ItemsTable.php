<?php

namespace App\Support\Table;

use App\Enums\ItemKind;
use App\Enums\LabelStatus;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemStock;
use App\Models\ItemUnit;
use App\Models\Location;
use App\Models\User;
use App\Support\Extensions\ItemExtensions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Items of the inventory. Filters (query parameters, lists comma separated, see FILTERS):
 * kind ("single", "bulk", "box"), category (with its sub categories), place (a location with all
 * below it, the boxes there and the pieces of bulk items there), condition (ids), stock ("short",
 * "consumable"), photo ("with", "without"), components ("has", "incomplete"), label status
 * ("label": App\Enums\LabelStatus; the older "unlabeled=1" means "Etikett fehlt"), retired, and
 * the filters of modules (App\Support\Extensions\ItemFilterProvider, e.g. "loan").
 *
 * Boxes are always closed and load their contents when opened (contents(), route
 * inventory.items.contents), with search and filters as well. Without search and filters the list
 * shows only the items whose box is not in the list itself (isGrouped()); with them, every hit.
 */
class ItemsTable extends Table
{
    /**
     * Most rows of the contents of a box at once, the rest is reached on the page of the box.
     *
     * @var int
     */
    public const CONTENTS_LIMIT = 200;

    /**
     * Query parameters of the filters of the core; filters of modules come on top.
     *
     * @var list<string>
     */
    public const FILTERS = ['kind', 'category', 'place', 'condition', 'stock', 'photo', 'components', 'label', 'unlabeled', 'short', 'retired'];

    /**
     * Notices of modules for the items of the current page, by item id.
     *
     * @var array<int, list<array<string, mixed>>>
     */
    private array $notices = [];

    /**
     * Pieces of bulk items of the current page that a module has away (lent, missing), by item id.
     *
     * @var array<int, int>
     */
    private array $away = [];

    /**
     * @param  bool  $onlyMisplaced  only items without place or away from their home (page "Ohne Platz")
     */
    public function __construct(Request $request, private readonly bool $onlyMisplaced = false)
    {
        parent::__construct($request);
    }

    /**
     * {@inheritDoc}
     */
    protected function prepareRows(Collection $models): void
    {
        $this->notices = app(ItemExtensions::class)->notices($models, $this->request->user());
        $this->away = app(ItemExtensions::class)->awayQuantities($models->modelKeys());
    }

    /**
     * {@inheritDoc}
     */
    protected function query(): Builder
    {
        return $this->scope()->with(['category.parent', 'condition', 'location', 'container', 'photos'])
            ->withCount(['contents' => fn (Builder $query) => $query->active(), 'stocksInside' => fn (Builder $query) => $query->where('quantity', '>', 0)])
            // bulk items: number of places with pieces, shown instead of a place
            ->withCount(['stocks' => fn (Builder $query) => $query->where('quantity', '>', 0)])
            // bulk items: places below their target ("Sollmenge"), for the badge "Mangel"
            ->withCount(['stocks as short_places_count' => fn (Builder $query) => $query->whereNotNull('target_quantity')->whereColumn('quantity', '<', 'target_quantity')]);
    }

    /**
     * Items of the page without filters: all, or those of "Ohne Platz".
     *
     * @return Builder<Item>
     */
    private function scope(): Builder
    {
        return $this->onlyMisplaced ? app(ItemExtensions::class)->misplaced() : Item::query();
    }

    /**
     * Check if the contents of boxes lie only below their box: neither searched nor filtered.
     */
    public function isGrouped(): bool
    {
        return trim((string) $this->request->query('search', '')) === ''
            && ! array_filter($this->request->only($this->filterKeys()));
    }

    /**
     * Query parameters of all filters, those of modules included.
     *
     * @return list<string>
     */
    public function filterKeys(): array
    {
        return [...self::FILTERS, ...array_map(fn ($filter) => $filter->key(), app(ItemExtensions::class)->filters())];
    }

    /**
     * Number of items with the current search and filters (without grouping), "123 Gegenstände".
     */
    public function total(): int
    {
        $query = $this->scope();
        $this->applySearch($query);
        $this->applyListFilters($query);

        return $query->count();
    }

    /**
     * Values of a filter given as comma separated list.
     *
     * @return list<string>
     */
    private function listOf(string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->request->query($key, '')))));
    }

    /**
     * Rows of the active items directly in a box, by name, at most CONTENTS_LIMIT.
     *
     * @return array{rows: list<array<string, mixed>>, more: int}
     */
    public static function contents(Item $box, ?User $user): array
    {
        $query = $box->contents()->active()
            ->with(['category.parent', 'condition', 'location', 'container', 'photos'])
            ->withCount(['contents' => fn (Builder $query) => $query->active(), 'stocksInside' => fn (Builder $query) => $query->where('quantity', '>', 0)]);
        $total = (clone $query)->count();
        $items = $query->reorder('name')->orderBy('id')->limit(self::CONTENTS_LIMIT)->get();
        $notices = app(ItemExtensions::class)->notices($items, $user);
        $away = app(ItemExtensions::class)->awayQuantities($items->modelKeys());
        $rows = $items->map(fn (Item $item) => self::rowFor($item, $notices[$item->id] ?? [], $away[$item->id] ?? 0))->values()->all();

        // pieces of bulk items in the box: the row of the item with the quantity in this box
        $stocks = $box->stocksInside()->where('quantity', '>', 0)
            ->whereHas('item', fn (Builder $query) => $query->whereNull('retired_at'))
            ->with(['item' => fn ($query) => $query->with(['category.parent', 'condition', 'photos'])])
            ->get()->sortBy(fn (ItemStock $stock) => $stock->item->name);
        $room = max(0, self::CONTENTS_LIMIT - count($rows));
        foreach ($stocks->take($room) as $stock) {
            $rows[] = [...self::rowFor($stock->item, []), 'quantity' => $stock->quantity, 'quantity_here' => $stock->quantity, 'in_box' => true];
        }

        return [
            'rows' => $rows,
            'more' => max(0, $total - self::CONTENTS_LIMIT) + max(0, $stocks->count() - $room),
        ];
    }

    /**
     * {@inheritDoc}
     */
    protected function applyFilters(Builder $query): void
    {
        $this->applyListFilters($query);

        // grouped: the contents of a box in the list are shown below the box
        if ($this->isGrouped()) {
            $query->where(fn (Builder $query) => $query->whereNull('items.container_id')
                ->orWhereNotIn('items.container_id', $this->scope()->whereNull('retired_at')->select('items.id')));
        }
    }

    /**
     * The filters of the list (see FILTERS and the filters of modules).
     *
     * @param  Builder<Item>  $query
     */
    private function applyListFilters(Builder $query): void
    {
        if ($this->request->boolean('retired')) {
            $query->whereNotNull('items.retired_at');
        } else {
            $query->whereNull('items.retired_at');
        }

        // "Art": single items, bulk items, boxes (several at once)
        if ($kinds = array_intersect($this->listOf('kind'), ['single', 'bulk', 'box'])) {
            $query->where(fn (Builder $query) => $query
                ->when(in_array('single', $kinds, true), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->where('items.kind', ItemKind::Single)->where('items.is_container', false)))
                ->when(in_array('bulk', $kinds, true), fn (Builder $query) => $query->orWhere('items.kind', ItemKind::Bulk))
                ->when(in_array('box', $kinds, true), fn (Builder $query) => $query->orWhere('items.is_container', true)));
        }

        if ($categoryId = $this->request->integer('category')) {
            $ids = Category::where('parent_id', $categoryId)->pluck('id')->push($categoryId);
            $query->whereIn('items.category_id', $ids);
        }

        // "Ort": a location with everything below it, the boxes there, and pieces of bulk items there
        if (($locationId = $this->request->integer('place')) && ($location = Location::find($locationId))) {
            $locations = $location->subtreeIds();
            $boxes = Item::query()->whereIn('location_id', $locations)->where('is_container', true)->select('id');
            $query->where(fn (Builder $query) => $query
                ->whereIn('items.location_id', $locations)
                ->orWhereIn('items.container_id', $boxes)
                ->orWhereHas('stocks', fn (Builder $query) => $query->where('quantity', '>', 0)
                    ->where(fn (Builder $query) => $query->whereIn('location_id', $locations)->orWhereIn('container_id', $boxes))));
        }

        // "Zustand": several at once; a single id of older links works as well
        if ($conditions = array_map('intval', $this->listOf('condition'))) {
            $query->whereIn('items.condition_id', $conditions);
        }

        // "Bestand": below the minimum stock or a place below its target; consumables
        $stock = $this->listOf('stock');
        if ($this->request->boolean('short') || in_array('short', $stock, true)) {
            $query->short();
        }
        if (in_array('consumable', $stock, true)) {
            $query->where('items.kind', ItemKind::Bulk)->whereIn('items.unit', ItemUnit::where('is_consumable', true)->select('name'));
        }

        // "Ausstattung": photo, components
        match ($this->request->query('photo')) {
            'with' => $query->whereHas('photos'),
            'without' => $query->whereDoesntHave('photos'),
            default => null,
        };
        match ($this->request->query('components')) {
            'has' => $query->whereHas('components'),
            // something missing, or a single item or box not checked complete since
            'incomplete' => $query->whereHas('components')->where(fn (Builder $query) => $query
                ->whereHas('components', fn (Builder $query) => $query->where('missing', '>', 0))
                ->orWhere(fn (Builder $query) => $query->where('items.kind', '!=', ItemKind::Bulk)->whereNull('items.components_checked_at'))),
            default => null,
        };

        if ($status = $this->labelStatus()) {
            $status->apply($query);
        }

        // filters of modules, e.g. the loan status
        foreach (app(ItemExtensions::class)->filters() as $filter) {
            $value = (string) $this->request->query($filter->key(), '');
            if ($value !== '' && in_array($value, array_column($filter->options(), 'value'), true)) {
                $filter->apply($query, $value);
            }
        }
    }

    /**
     * Label status of the filter "Etikett", null for all.
     */
    private function labelStatus(): ?LabelStatus
    {
        if ($this->request->boolean('unlabeled')) {
            return LabelStatus::Missing;
        }

        return LabelStatus::tryFrom((string) $this->request->query('label', ''));
    }

    /**
     * {@inheritDoc}
     *
     * @param  Item  $model
     */
    protected function row(Model $model): array
    {
        return self::rowFor($model, $this->notices[$model->id] ?? [], $this->away[$model->id] ?? 0);
    }

    /**
     * Row of an item, also for the contents of a box.
     *
     * @param  list<array<string, mixed>>  $notices  notices of the modules for this item
     * @param  int  $away  pieces of a bulk item a module has away (lent, missing)
     * @return array<string, mixed>
     */
    public static function rowFor(Item $model, array $notices, int $away = 0): array
    {
        return [
            'id' => $model->id,
            'number' => $model->number,
            'name' => $model->name,
            'category' => $model->category?->fullName(),
            'quantity' => $model->quantity,
            // pieces of a bulk item that are there ("vorhanden"), without those away
            'quantity_here' => $model->kind === ItemKind::Bulk ? max(0, $model->quantity - $away) : null,
            'unit' => $model->unit,
            'kind' => $model->kind->value,
            'is_container' => $model->is_container,
            'condition' => $model->condition->name,
            'condition_is_defect' => $model->condition->is_defect,
            'place' => Item::placeSummary($model->place()),
            'away_from_home' => $model->isAwayFromHome(),
            'retired' => $model->isRetired(),
            'photo_url' => $model->photos->first()?->thumbUrl(),
            'label_printed_at' => $model->label_printed_at?->toIso8601String(),
            'label_status' => LabelStatus::of($model)->value,
            // active items and bulk places directly in the box, opened in the list
            'contents_count' => $model->is_container ? (int) $model->contents_count + (int) $model->stocks_inside_count : 0,
            // bulk item: places with pieces (instead of a place)
            'places_count' => $model->kind === ItemKind::Bulk ? (int) $model->stocks_count : null,
            // bulk item below its minimum stock or with a place below its target ("Mangel")
            'short' => $model->isShort() || (int) ($model->short_places_count ?? 0) > 0,
            'min_quantity' => $model->min_quantity,
            // short notices of modules, e.g. "ausgegeben bis 12.11."
            'badges' => array_values(array_filter(array_map(
                fn (array $notice) => $notice['badge'] ? ['text' => $notice['badge'], 'variant' => $notice['variant']] : null,
                $notices,
            ))),
        ];
    }

    /**
     * {@inheritDoc}
     */
    protected function searchColumns(): array
    {
        return ['number', 'ean', 'name', 'description', 'category.name', 'location.full_code', 'container.number'];
    }

    /**
     * {@inheritDoc}
     */
    protected function sorts(): array
    {
        return [
            'number' => 'items.number',
            'name' => 'items.name',
            // "Neueste zuerst" is "created" descending
            'created' => 'items.created_at',
            'quantity' => 'items.quantity',
            'category' => fn (Builder $query, string $direction) => $query->orderBy(
                Category::select('name')->whereColumn('categories.id', 'items.category_id'),
                $direction,
            ),
            // the code of the location, else the number of the box it lies in
            'place' => fn (Builder $query, string $direction) => $query->orderByRaw(
                'coalesce((select full_code from locations where locations.id = items.location_id), (select boxes.number from items as boxes where boxes.id = items.container_id)) '.($direction === 'desc' ? 'desc' : 'asc'),
            ),
            'condition' => fn (Builder $query, string $direction) => $query->orderBy(
                ItemCondition::select('name')->whereColumn('item_conditions.id', 'items.condition_id'),
                $direction,
            ),
        ];
    }

    /**
     * {@inheritDoc}
     */
    protected function applyDefaultSort(Builder $query): void
    {
        $query->orderBy('items.name');
    }
}

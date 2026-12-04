<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Support\AvailabilityBars;
use Modules\Catalog\Support\CatalogEntries;
use Modules\Catalog\Support\CatalogEntry;
use Modules\Catalog\Support\SelectionCheck;
use Modules\Loans\Support\Availability;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Catalog of a portal for guests (documentation/CATALOG.md): entries with photo and how much is
 * free in the chosen time, the page of an entry, the free times of an entry as bars and the photos.
 * Guests see names, categories, descriptions, photos, numbers and free times only.
 */
class CatalogController extends Controller
{
    public function __construct(private readonly CatalogEntries $entries) {}

    /**
     * The catalog, 24 entries per page, with search, category and time.
     */
    public function index(Request $request): Response
    {
        $portal = $this->portal($request);
        [$from, $to] = $this->period($request);
        $all = $this->entries->all($portal);
        $categoryId = $request->integer('category') ?: null;
        $found = $this->entries->all($portal, $request->query('search'), $categoryId);

        $page = max(1, $request->integer('page', 1));
        $slice = $found->forPage($page, CatalogEntries::PER_PAGE)->values();
        $free = $from && $to ? $this->entries->free($portal, $slice, $from, $to) : [];

        return Inertia::render('Catalog::Index', [
            'portal' => $this->portalFields($portal),
            'entries' => $slice->map(fn (CatalogEntry $entry) => [...$this->entries->fields($entry), 'free' => $free[$entry->id()] ?? null])->all(),
            'pagination' => ['page' => $page, 'last' => max(1, (int) ceil($found->count() / CatalogEntries::PER_PAGE)), 'total' => $found->count()],
            'categories' => $this->categories($all),
            'filters' => [
                'search' => $request->query('search'),
                'category' => $categoryId,
                'from' => $from?->toIso8601String(),
                'to' => $to?->toIso8601String(),
            ],
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex']);
    }

    /**
     * Page of an entry: photos, description, how much there is and is free, box contents if public.
     */
    public function show(Request $request, int $item): Response|RedirectResponse
    {
        $portal = $this->portal($request);
        $entry = $this->entries->find($portal, $item);
        if ($entry === null) {
            // an old link: the id of an entry is its first piece, which can change
            $current = $this->entries->entryWith($portal, $item) ?? abort(404);

            return redirect()->route("catalog.{$portal->value}.item", ['item' => $current->id(), ...$request->query()]);
        }
        [$from, $to] = $this->period($request);
        $first = $entry->first();

        return Inertia::render('Catalog::Item', [
            'portal' => $this->portalFields($portal),
            'entry' => [
                ...$this->entries->fields($entry),
                'free' => $from && $to ? $this->entries->freeOf($entry, $from, $to) : null,
                'photos' => $this->entries->photoUrls($entry),
                'contents' => $entry->kind() === 'box' && $first->public_contents ? $this->entries->contentsOf($first) : null,
            ],
            'filters' => ['from' => $from?->toIso8601String(), 'to' => $to?->toIso8601String()],
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex']);
    }

    /**
     * Taken times of an entry between two days for the bars: times and quantities only.
     */
    public function availability(Request $request, AvailabilityBars $bars): JsonResponse
    {
        $validated = $request->validate([
            'entry' => ['required', 'integer'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
        ]);
        $entry = $this->entries->find($this->portal($request), (int) $validated['entry']) ?? abort(404);
        $from = Carbon::parse($validated['from'])->setTimezone(config('app.timezone'));
        // at most a few weeks at once
        $to = Carbon::parse($validated['to'])->setTimezone(config('app.timezone'))->min($from->copy()->addWeeks(6));

        return response()->json(['total' => $entry->total(), 'bars' => $bars->of($entry, $from, $to)]);
    }

    /**
     * Check of the cart: per line the current entry, how much there is, is free and can be
     * chosen, a fresh preview and notes (SelectionCheck). Names and quantities only.
     */
    public function selection(Request $request, SelectionCheck $selection): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['array', 'max:'.SelectionCheck::MAX_LINES],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.box' => ['nullable', 'integer'],
        ]);
        [$from, $to] = $this->period($request);

        return response()->json([
            'lines' => $selection->check($this->portal($request), array_values($validated['items'] ?? []), $from, $to),
            'max_lines' => SelectionCheck::MAX_LINES,
        ])->withHeaders(['X-Robots-Tag' => 'noindex']);
    }

    /**
     * Photo of a released item, or of an item in a released box with public contents, for guests;
     * the link is signed and expires.
     */
    public function photo(Request $request, ItemPhoto $photo, Availability $availability): StreamedResponse
    {
        $item = $photo->item;
        abort_if($item === null || $item->isRetired() || $photo->condition_change_id !== null, 404);
        $released = fn (Item $item) => $item->catalog_public || $item->catalog_councils;
        abort_unless($released($item) || Item::whereIn('id', $availability->boxesAround($item))->where('public_contents', true)->get()->contains($released), 404);

        return $photo->response($request->boolean('thumb'), [
            'Cache-Control' => 'private, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * Portal of the route (set by the middleware PortalAccess).
     */
    private function portal(Request $request): Portal
    {
        return $request->attributes->get('catalog.portal');
    }

    /**
     * @return array{key: string, label: string, path: string}
     */
    private function portalFields(Portal $portal): array
    {
        return ['key' => $portal->value, 'label' => $portal->label(), 'path' => $portal->path()];
    }

    /**
     * Chosen time of the query ("from", "to"), both null without a valid time.
     *
     * @return array{0: Carbon|null, 1: Carbon|null}
     */
    private function period(Request $request): array
    {
        try {
            $from = $request->filled('from') ? Carbon::parse((string) $request->query('from'))->setTimezone(config('app.timezone')) : null;
            $to = $request->filled('to') ? Carbon::parse((string) $request->query('to'))->setTimezone(config('app.timezone')) : null;
        } catch (\Throwable) {
            return [null, null];
        }

        return $from && $to && $to->gt($from) ? [$from, $to] : [null, null];
    }

    /**
     * Categories that have entries, the main ones with their sub categories, for the filter.
     *
     * @param  Collection<int, CatalogEntry>  $entries
     * @return list<array{id: int, name: string, children: list<array{id: int, name: string}>}>
     */
    private function categories($entries): array
    {
        $used = $entries->map(fn (CatalogEntry $entry) => $entry->first()->category)->filter()->unique('id');
        $ids = $used->flatMap(fn (Category $category) => array_filter([$category->id, $category->parent_id]))->unique();

        return Category::whereNull('parent_id')->whereIn('id', $ids)->with(['children' => fn ($query) => $query->whereIn('id', $ids)->orderBy('name')])->orderBy('name')->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'children' => $category->children->map(fn (Category $child) => ['id' => $child->id, 'name' => $child->name])->values()->all(),
            ])->values()->all();
    }
}

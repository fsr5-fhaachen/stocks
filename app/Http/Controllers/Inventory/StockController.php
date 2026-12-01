<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\StockBook;
use App\Enums\ItemKind;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemStock;
use App\Support\Inventory\CodeLookup;
use App\Support\Products\Gtin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock of bulk items per place: the page "Mengenartikel" (what lies in "Eingang", what is below
 * its minimum or target), booking new pieces into "Eingang" ("Nachbuchen", from "Erfassen"), the
 * search of bulk items for it, "+" at a place (out of "Eingang"), the target quantity of a place
 * ("Sollmenge"), and filling a box or location up to its targets ("Auffüllen").
 * Moving pieces ("Einpacken", "Einräumen") is a move (MoveController). See documentation/INVENTORY.md.
 */
class StockController extends Controller
{
    /**
     * The page "Mengenartikel": what lies in "Eingang" to be put away, and what is below its minimum
     * stock or a place below its target. New pieces are booked in at "Erfassen" ("Nachbuchen").
     */
    public function index(): Response
    {
        $incoming = ItemStock::query()
            ->where('place_key', ItemStock::INCOMING)
            ->where('quantity', '>', 0)
            ->whereHas('item', fn ($query) => $query->whereNull('retired_at'))
            ->with(['item.homeLocation', 'item.homeContainer', 'item.stocks.location', 'item.stocks.container'])
            ->latest('updated_at')
            ->get()
            ->map(fn (ItemStock $stock) => [
                'id' => $stock->item->id,
                'number' => $stock->item->number,
                'name' => $stock->item->name,
                'unit' => $stock->item->unit,
                'quantity' => $stock->quantity,
                'since' => $stock->updated_at?->toIso8601String(),
                'home' => Item::placeSummary($stock->item->home()),
                'stocks' => $stock->item->stocks->map(fn (ItemStock $entry) => $entry->summary())->values(),
            ]);

        // below the minimum stock, or places below their target, with what "Auffüllen" can bring
        $short = Item::query()->short()->with(['stocks' => fn ($query) => $query->with(['location', 'container'])])
            ->orderBy('name')->limit(200)->get()
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'number' => $item->number,
                'name' => $item->name,
                'unit' => $item->unit,
                'quantity' => $item->quantity,
                'min_quantity' => $item->min_quantity,
                'below_minimum' => $item->isShort(),
                'incoming' => (int) $item->stocks->firstWhere('place_key', ItemStock::INCOMING)?->quantity,
                'places' => $item->stocks->filter(fn (ItemStock $stock) => $stock->isShort())->map(fn (ItemStock $stock) => $stock->summary())->values(),
            ]);

        return Inertia::render('Inventory/BulkItems', ['incoming' => $incoming, 'short' => $short]);
    }

    /**
     * Old address of the page ("Wareneingang"): to "Mengenartikel".
     */
    public function legacy(): RedirectResponse
    {
        return to_route('inventory.bulk-items');
    }

    /**
     * Bulk items for "Nachbuchen" by name, number or barcode of the packaging, at most 8 (json).
     */
    public function search(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        if (mb_strlen($search) < 2) {
            return response()->json([]);
        }
        $ean = Gtin::normalize($search);

        $items = Item::active()->where('kind', ItemKind::Bulk)
            ->where(fn ($query) => $query
                ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('number', $search)
                ->when($ean !== null, fn ($query) => $query->orWhere('ean', $ean)))
            // exact number or barcode first, then by name
            ->orderByRaw('case when number = ? or ean = ? then 0 else 1 end', [$search, $ean ?? ''])
            ->orderBy('name')
            ->limit(8)
            ->get();

        return response()->json($items->map(fn (Item $item) => [
            'id' => $item->id,
            'number' => $item->number,
            'name' => $item->name,
            'unit' => $item->unit,
            'quantity' => $item->quantity,
            'ean' => $item->ean,
        ])->values());
    }

    /**
     * Book new pieces of a bulk item into "Eingang" ("Nachbuchen" at "Erfassen"). The item is the
     * one chosen in the search (item_id), or found by its number (scan of the label) or the barcode
     * of the packaging (EAN).
     */
    public function receive(Request $request, CodeLookup $codes, StockBook $stock): RedirectResponse
    {
        $validated = $request->validate([
            'item_id' => ['nullable', 'integer'],
            'code' => ['nullable', 'required_without:item_id', 'string', 'max:200'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $item = isset($validated['item_id'])
            ? $this->bulkItemOf($codes, (string) Item::findOrFail($validated['item_id'])->number)
            : $this->bulkItemOf($codes, $validated['code']);
        $stock->receive($request->user(), $item, $validated['quantity'], null, $validated['note'] ?? null);

        return back()->with('success', "{$validated['quantity']} {$item->unit} von {$item->number} {$item->name} liegen im Eingang.");
    }

    /**
     * Target quantity ("Sollmenge") of a place of a bulk item, from its row (item page, box
     * contents, location). Empty clears it. Counting is no own action: more pieces come out of
     * "Eingang" (add()), fewer leave with "Verbraucht" or "Ausmustern" (Entscheidung von Maurice).
     */
    public function update(Request $request, Item $item, StockBook $stock): RedirectResponse
    {
        $validated = $request->validate([
            'place' => ['required', 'string', 'max:20'],
            'target_quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        $place = StockBook::sourceOf($item, $validated['place'], 'place');
        if ($place === null) {
            throw ValidationException::withMessages(['target_quantity' => 'Der Eingang hat keine Sollmenge, er wird geleert, nicht gefüllt.']);
        }
        $stock->setTarget($item, $place, $validated['target_quantity'] ?? null);
        $code = Item::placeSummary($place)['code'];

        return back()->with('success', isset($validated['target_quantity'])
            ? "In {$code} sollen {$validated['target_quantity']} {$item->unit} liegen."
            : "{$item->name} hat in {$code} keine Sollmenge mehr.");
    }

    /**
     * "+" at a place: pieces out of "Eingang" to this place (enough must lie there); at "Eingang"
     * itself new pieces ("Wareneingang", needs inventory.edit).
     */
    public function add(Request $request, Item $item, StockBook $stock): RedirectResponse
    {
        $validated = $request->validate([
            'place' => ['required', 'string', 'max:20'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $place = StockBook::sourceOf($item, $validated['place'], 'place');
        $quantity = $validated['quantity'];

        if ($place === null) {
            abort_unless($request->user()->can('inventory.edit'), 403);
            $stock->receive($request->user(), $item, $quantity, null, $validated['note'] ?? null);

            return back()->with('success', "{$quantity} {$item->unit} von {$item->number} liegen im Eingang.");
        }

        $incoming = ItemStock::for($item, null)->quantity;
        if ($incoming < $quantity) {
            throw ValidationException::withMessages(['quantity' => $incoming === 0
                ? "Im Eingang liegt nichts von {$item->number}. Erst nachbuchen (Erfassen › Mengenartikel nachbuchen)."
                : "Im Eingang liegen nur {$incoming} {$item->unit}."]);
        }
        $stock->transfer($request->user(), $item, null, $place, $quantity, $validated['note'] ?? 'Aus dem Eingang.');

        return back()->with('success', "{$quantity} {$item->unit} aus dem Eingang liegen jetzt in ".Item::placeSummary($place)['code'].'.');
    }

    /**
     * Target quantity ("Sollmenge") of a bulk item at a box or location, also where nothing of it
     * lies yet ("0 / soll 8"); "Auffüllen" then brings the pieces. An empty target clears it.
     */
    public function target(Request $request, CodeLookup $codes, StockBook $stock): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:200'],
            'place_code' => ['required', 'string', 'max:200'],
            'target_quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        $item = $this->bulkItemOf($codes, $validated['code']);
        $place = $codes->findPlace($validated['place_code'])
            ?? throw ValidationException::withMessages(['place_code' => $codes->notFoundMessage($validated['place_code'], place: true)]);

        $stock->setTarget($item, $place, $validated['target_quantity'] ?? null);
        $code = Item::placeSummary($place)['code'];

        return back()->with('success', isset($validated['target_quantity'])
            ? "In {$code} sollen {$validated['target_quantity']} {$item->unit} {$item->name} liegen."
            : "{$item->name} hat in {$code} keine Sollmenge mehr.");
    }

    /**
     * "Auffüllen": every bulk item below its target at a box or location gets the missing pieces
     * from "Eingang", as far as "Eingang" has them.
     */
    public function fill(Request $request, CodeLookup $codes, StockBook $stock): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:200']]);
        $place = $codes->findPlace($validated['code'])
            ?? throw ValidationException::withMessages(['code' => $codes->notFoundMessage($validated['code'], place: true)]);

        $filled = [];
        $missing = [];
        $short = ItemStock::query()->at($place)->whereNotNull('target_quantity')->whereColumn('quantity', '<', 'target_quantity')
            ->whereHas('item', fn ($query) => $query->whereNull('retired_at'))->with('item')->get();
        foreach ($short as $entry) {
            $item = $entry->item;
            $incoming = ItemStock::for($item, null)->quantity;
            $pieces = min($entry->target_quantity - $entry->quantity, $incoming);
            if ($pieces > 0) {
                $stock->transfer($request->user(), $item, null, $place, $pieces, 'Aufgefüllt.');
                $filled[] = "{$pieces} {$item->unit} {$item->name}";
            }
            if ($entry->target_quantity - $entry->quantity > $pieces) {
                $missing[] = ($entry->target_quantity - $entry->quantity - $pieces)." {$item->unit} {$item->name}";
            }
        }

        $code = Item::placeSummary($place)['code'];
        if ($short->isEmpty()) {
            return back()->with('success', "In {$code} fehlt nichts.");
        }
        $message = $filled === [] ? "Im Eingang liegt nichts für {$code}." : 'Aufgefüllt: '.implode(', ', $filled).'.';
        if ($missing !== []) {
            return back()->with('warning', $message.' Es fehlen noch '.implode(', ', $missing).'.');
        }

        return back()->with('success', $message);
    }

    /**
     * Active bulk item of a code: its number or the barcode of its packaging.
     *
     * @throws ValidationException
     */
    private function bulkItemOf(CodeLookup $codes, string $code): Item
    {
        $found = $codes->find($code);
        if ($found === null && ($ean = Gtin::normalize($code)) !== null) {
            $found = Item::active()->where('kind', ItemKind::Bulk)->where('ean', $ean)->orderBy('id')->first();
        }
        if (! $found instanceof Item) {
            throw ValidationException::withMessages(['code' => $codes->notFoundMessage($code)]);
        }
        if (! $found->isBulk()) {
            throw ValidationException::withMessages(['code' => "{$found->number} ist kein Mengenartikel. Einzelstücke legst du über „Erfassen“ an."]);
        }
        if ($found->isRetired()) {
            throw ValidationException::withMessages(['code' => "{$found->number} ist ausgemustert."]);
        }

        return $found;
    }
}

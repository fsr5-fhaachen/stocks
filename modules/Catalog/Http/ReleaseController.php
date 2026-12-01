<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Release of several items at once from the item list ("Im Verleih zeigen").
 */
class ReleaseController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'catalog_public' => ['required', 'boolean'],
            'catalog_councils' => ['required', 'boolean'],
        ]);

        // one by one, so the audit log of every item shows the change
        $items = Item::active()->whereIn('id', $validated['ids'])->get();
        $items->each(fn (Item $item) => $item->update([
            'catalog_public' => $request->boolean('catalog_public'),
            'catalog_councils' => $request->boolean('catalog_councils'),
        ]));

        return back()->with('success', $items->count() === 1 ? 'Die Freigabe wurde gespeichert.' : "Die Freigabe von {$items->count()} Gegenständen wurde gespeichert.");
    }
}

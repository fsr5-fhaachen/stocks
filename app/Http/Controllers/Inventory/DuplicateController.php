<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\DuplicateItem;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Support\Inventory\ItemNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Duplicate an item or a box with its contents (documentation/INVENTORY.md#duplizieren).
 */
class DuplicateController extends Controller
{
    public function __construct(private readonly DuplicateItem $duplicate) {}

    /**
     * What duplicating would do, for the dialog: the names, the number of new items and the bulk
     * items without enough pieces in "Eingang" (json).
     */
    public function preview(Request $request, Item $item): JsonResponse
    {
        $validated = $request->validate([
            'copies' => ['required', 'integer', 'min:1', 'max:'.DuplicateItem::MAX_COPIES],
            'number_names' => ['boolean'],
            'contents' => ['nullable', 'array'],
            'contents.*' => ['string', 'max:30'],
        ]);
        $copies = (int) $validated['copies'];
        $contents = $request->has('contents') ? ($validated['contents'] ?? []) : null;

        try {
            $names = $request->boolean('number_names', true)
                ? ItemNames::forDuplicates($item, $copies)
                : ['original' => null, 'copies' => array_fill(0, $copies, $item->name)];
        } catch (ValidationException $exception) {
            $names = ['original' => null, 'copies' => [], 'error' => Arr::first(Arr::flatten($exception->errors()))];
        }

        return response()->json([
            'names' => $names,
            ...$this->duplicate->plan($item, $copies, $contents),
            'max_items' => DuplicateItem::MAX_ITEMS,
        ]);
    }

    /**
     * Make the copies; back to the item with the list of the new items.
     */
    public function store(Request $request, Item $item): RedirectResponse
    {
        $validated = $request->validate([
            'copies' => ['required', 'integer', 'min:1', 'max:'.DuplicateItem::MAX_COPIES],
            'number_names' => ['boolean'],
            'condition_id' => ['required', 'integer', 'exists:item_conditions,id'],
            'take' => ['array'],
            'take.*' => ['string', Rule::in(DuplicateItem::TAKE)],
            'contents' => ['nullable', 'array'],
            'contents.*' => ['string', 'max:30'],
            'short' => ['boolean'],
        ]);

        $result = $this->duplicate->handle(
            $request->user(),
            $item,
            (int) $validated['copies'],
            ItemCondition::findOrFail($validated['condition_id']),
            array_fill_keys($validated['take'] ?? [], true),
            $request->has('contents') ? ($validated['contents'] ?? []) : null,
            $request->boolean('number_names', true),
            $request->boolean('short'),
        );

        $photosMissing = DuplicateItem::photosMessage($this->duplicate->copyPhotos($result['photos']));
        $count = count($result['items']);
        $message = ($count === 1 ? '1 Gegenstand wurde' : "{$count} Gegenstände wurden").' angelegt, noch ohne Etikett.';
        if ($result['renamed'] !== null) {
            $message .= " Das Original heißt jetzt „{$result['renamed']}“.";
        }

        return back()
            ->with('success', $message)
            ->with('warning', implode(' ', array_filter([
                $result['short'] !== [] ? 'Nicht genug im Eingang für '.implode(', ', $result['short']).': Die Kopien haben eine Sollmenge und zeigen „Mangel“.' : null,
                $photosMissing,
            ])) ?: null)
            ->with('created', array_map(fn (Item $new) => $new->only(['id', 'number', 'name']), $result['items']));
    }
}

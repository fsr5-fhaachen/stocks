<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\ChangeItemCondition;
use App\Actions\Inventory\DeleteItem;
use App\Actions\Inventory\DuplicateItem;
use App\Actions\Inventory\MoveItem;
use App\Actions\Inventory\RetireItem;
use App\Enums\RetireReason;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Support\Extensions\ItemExtensions;
use App\Support\Inventory\CodeLookup;
use App\Support\Inventory\Placement;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Actions on the items chosen in the list (documentation/INVENTORY.md#mehrfachaktionen). Each
 * item goes through the same action as on its own page; what does not work for an item (a bulk
 * item, something lent or booked, an item with history that can not be deleted) is skipped and
 * named, the rest is done. Duplicating is the exception: all or nothing.
 */
class ItemBatchController extends Controller
{
    /**
     * Most items of one action.
     */
    public const MAX_ITEMS = 200;

    public function __construct(private readonly ItemExtensions $extensions) {}

    /**
     * Duplicate the chosen single items and boxes, each with the same choices.
     */
    public function duplicate(Request $request, DuplicateItem $duplicate): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->idRules(),
            'copies' => ['required', 'integer', 'min:1', 'max:'.DuplicateItem::MAX_COPIES],
            'number_names' => ['boolean'],
            'take' => ['array'],
            'take.*' => ['string', Rule::in(DuplicateItem::TAKE)],
            'with_contents' => ['boolean'],
            'short' => ['boolean'],
        ]);
        $items = $this->items($validated['ids']);
        $bulk = $items->filter(fn (Item $item) => $item->isBulk());
        $items = $items->reject(fn (Item $item) => $item->isBulk() || $item->isRetired());
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'Unter den gewählten ist nichts, was sich duplizieren lässt (Mengenartikel gehen nicht).']);
        }

        $copies = (int) $validated['copies'];
        $contents = $request->boolean('with_contents') ? null : [];
        $total = $items->sum(fn (Item $item) => $duplicate->plan($item, $copies, $contents)['items']);
        if ($total > DuplicateItem::MAX_ITEMS) {
            throw ValidationException::withMessages(['copies' => "Das wären {$total} neue Gegenstände, höchstens ".DuplicateItem::MAX_ITEMS.' gehen auf einmal.']);
        }

        $count = 0;
        $lacking = [];
        DB::transaction(function () use ($request, $duplicate, $items, $copies, $contents, $validated, &$count, &$lacking) {
            foreach ($items as $item) {
                $result = $duplicate->handle(
                    $request->user(),
                    $item,
                    $copies,
                    $item->condition,
                    array_fill_keys($validated['take'] ?? [], true),
                    $contents,
                    $request->boolean('number_names', true),
                    $request->boolean('short'),
                );
                $count += count($result['items']);
                $lacking = [...$lacking, ...$result['short']];
            }
        });

        return back()
            ->with('success', ($count === 1 ? '1 Gegenstand wurde' : "{$count} Gegenstände wurden").' angelegt, noch ohne Etikett.')
            ->with('warning', $this->warning([
                ...$bulk->map(fn (Item $item) => "{$item->number}: Mengenartikel lassen sich nicht duplizieren.")->all(),
                ...($lacking ? ['Nicht genug im Eingang für '.implode(', ', array_unique($lacking)).': Die Kopien haben eine Sollmenge und zeigen „Mangel“.'] : []),
            ]));
    }

    /**
     * Move the chosen items to one place, or make it their home ("Ort / Stammplatz / Beides").
     */
    public function move(Request $request, CodeLookup $codes, MoveItem $moveItem): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->idRules(),
            'target_code' => ['required', 'string', 'max:50'],
            'mode' => ['nullable', Rule::in(['place', 'home', 'both'])],
        ]);
        $mode = $validated['mode'] ?? 'place';
        if ($mode !== 'place' && ! $request->user()->can('inventory.edit')) {
            throw ValidationException::withMessages(['mode' => 'Den Stammplatz ändern darfst du nicht.']);
        }
        $target = $codes->findPlace($validated['target_code'])
            ?? throw ValidationException::withMessages(['target_code' => "Zu {$validated['target_code']} gibt es keinen Standort und keine Box."]);

        return $this->each($validated['ids'], 'umgelagert', function (Item $item) use ($request, $moveItem, $target, $mode) {
            if ($item->isBulk()) {
                throw ValidationException::withMessages(['item' => 'Mengenartikel lagert man je Stelle um.']);
            }
            DB::transaction(function () use ($request, $moveItem, $item, $target, $mode) {
                if ($mode !== 'home' && ! $item->place()?->is($target)) {
                    $moveItem->handle($request->user(), $item, $target);
                }
                if ($mode !== 'place') {
                    Placement::check($item, $target, 'target');
                    $item->setHome($target);
                    $item->save();
                }
            });
        });
    }

    /**
     * Give the chosen items a category, or none.
     */
    public function category(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->idRules(),
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        return $this->each($validated['ids'], 'geändert', fn (Item $item) => $item->update(['category_id' => $validated['category_id'] ?? null]));
    }

    /**
     * Change the condition of the chosen items, with one reason for all. A booked item is skipped
     * when the condition is a defect: that takes it from its booking, which is asked on its page.
     */
    public function condition(Request $request, ChangeItemCondition $changeCondition): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->idRules(),
            'condition_id' => ['required', 'integer', 'exists:item_conditions,id'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $condition = ItemCondition::findOrFail($validated['condition_id']);

        return $this->each($validated['ids'], 'geändert', function (Item $item) use ($request, $changeCondition, $condition, $validated) {
            if ($item->condition_id === $condition->id) {
                return;
            }
            if ($condition->is_defect && ! $item->condition->is_defect) {
                $this->ensureNotBooked($item, 'als defekt markieren');
            }
            $changeCondition->handle($request->user(), $item, $condition, $validated['reason']);
        });
    }

    /**
     * Mark the chosen items as "Kein Etikett nötig" or take the mark away.
     */
    public function noLabel(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->idRules(),
            'no_label' => ['required', 'boolean'],
        ]);

        return $this->each($validated['ids'], 'geändert', fn (Item $item) => $item->update(['no_label' => $validated['no_label']]));
    }

    /**
     * Retire the chosen single items and boxes. Booked items are skipped, like lent ones.
     */
    public function retire(Request $request, RetireItem $retireItem): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->idRules(),
            'reason' => ['required', Rule::in(array_column(RetireReason::choices(), 'value'))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $reason = RetireReason::from($validated['reason']);

        return $this->each($validated['ids'], 'ausgemustert', function (Item $item) use ($request, $retireItem, $reason, $validated) {
            if ($item->isBulk()) {
                throw ValidationException::withMessages(['item' => 'Mengenartikel mustert man je Stelle aus.']);
            }
            $this->ensureNotBooked($item, 'ausmustern');
            $retireItem->handle($request->user(), $item, $reason, $validated['note'] ?? null);
        });
    }

    /**
     * Delete the chosen items that were created by mistake; those with history stay.
     */
    public function destroy(Request $request, DeleteItem $deleteItem): RedirectResponse
    {
        $validated = $request->validate($this->idRules());

        return $this->each($validated['ids'], 'gelöscht', fn (Item $item) => $deleteItem->handle($item));
    }

    /**
     * A booked item is asked about on its own page, the list skips it.
     *
     * @throws ValidationException
     */
    private function ensureNotBooked(Item $item, string $action): void
    {
        if (($reservations = $this->extensions->reservationsOf($item)) !== []) {
            throw ValidationException::withMessages(['item' => 'gebucht ('.implode(' ', $reservations).") – am Gegenstand {$action}."]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function idRules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'ids.*' => ['integer'],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Item>
     */
    private function items(array $ids): Collection
    {
        return Item::whereKey($ids)->with('condition')->orderBy('number')->get();
    }

    /**
     * Run an action on each chosen item; what fails is skipped and named with its reason.
     *
     * @param  list<int>  $ids
     * @param  Closure(Item): mixed  $action
     */
    private function each(array $ids, string $done, Closure $action): RedirectResponse
    {
        $count = 0;
        $skipped = [];
        foreach ($this->items($ids) as $item) {
            try {
                $action($item);
                $count++;
            } catch (ValidationException $exception) {
                $skipped[] = "{$item->number}: ".Arr::first(Arr::flatten($exception->errors()));
            }
        }

        return back()
            ->with('success', $count ? ($count === 1 ? "1 Gegenstand {$done}." : "{$count} Gegenstände {$done}.") : null)
            ->with('warning', $this->warning($skipped));
    }

    /**
     * @param  list<string>  $skipped
     */
    private function warning(array $skipped): ?string
    {
        return $skipped === [] ? null : 'Übersprungen: '.implode(' · ', $skipped);
    }
}

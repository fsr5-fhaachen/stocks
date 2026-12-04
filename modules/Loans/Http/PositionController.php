<?php

namespace Modules\Loans\Http;

use App\Enums\RetireReason;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Support\Inventory\CodeLookup;
use App\Support\Surface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Actions\ChangePositions;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Support\Availability;

/**
 * Positions of a loan: added by search or scan, changed, removed.
 */
class PositionController extends Controller
{
    public function __construct(private readonly ChangePositions $positions, private readonly CodeLookup $codes) {}

    /**
     * Add an item by its id or by a scanned code.
     */
    public function store(Request $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validate([
            'item_id' => ['nullable', 'integer', 'exists:items,id'],
            'code' => ['nullable', 'string', 'max:200'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            // bulk item: the place its pieces leave from at the issue (item_stocks.place_key)
            'from' => ['nullable', 'string', 'max:20'],
            'stay' => ['nullable', 'boolean'],
        ]);

        $item = isset($validated['item_id']) ? Item::findOrFail($validated['item_id']) : $this->codes->find((string) ($validated['code'] ?? ''));
        if (! $item instanceof Item) {
            throw ValidationException::withMessages(['item' => $this->codes->notFoundMessage((string) ($validated['code'] ?? ''))]);
        }

        $this->positions->add($loan, $item->load('condition'), $validated['quantity'] ?? 1, $validated['from'] ?? null);

        // the page of the loan, unless the page that added it stays ("stay": the picker on the loan,
        // its form and the issue); on the kiosk (no loan page) always the page that added it
        $target = $request->boolean('stay') ? null : Surface::link('loans.show', $loan);

        return ($target ? redirect($target) : back())->with('success', "{$item->number} {$item->name} ist in der Buchung.");
    }

    /**
     * Change the quantity of a bulk item.
     */
    public function update(Request $request, Loan $loan, LoanItem $position): RedirectResponse
    {
        $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1']]);
        $this->positions->setQuantity($loan, $position, $validated['quantity']);

        return back();
    }

    /**
     * Pieces of a bulk position used up or retired before the issue: off the stock and off the
     * position. "verbraucht" needs inventory.move, the other reasons inventory.retire.
     */
    public function takeOff(Request $request, Loan $loan, LoanItem $position): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::enum(RetireReason::class)->except([RetireReason::Merged])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $reason = RetireReason::from($validated['reason']);
        abort_unless($request->user()->can($reason === RetireReason::Consumed ? 'inventory.move' : 'inventory.retire'), 403);

        $item = $position->item;
        $this->positions->takeOff($request->user(), $loan, $position, $validated['quantity'], $reason, $validated['note'] ?? null);

        return back()->with('success', "{$validated['quantity']} {$item->unit} von {$item->number} als {$reason->label()} ausgebucht, die Position ist kleiner.");
    }

    /**
     * Take a position out of the loan.
     */
    public function destroy(Loan $loan, LoanItem $position): RedirectResponse
    {
        $this->positions->remove($loan, $position);

        return back()->with('success', "{$position->item->number} ist nicht mehr in der Buchung.");
    }

    /**
     * Search items to add (json): name or number, with the availability in the time of the loan.
     */
    public function search(Request $request, Availability $availability): JsonResponse
    {
        $search = trim((string) $request->query('search'));
        $loan = Loan::find($request->integer('loan'));
        if ($search === '' || $loan === null) {
            return response()->json([]);
        }

        $items = Item::active()->with('condition')
            ->where(fn (Builder $query) => $query->whereLike('name', "%{$search}%")->orWhereLike('number', "%{$search}%"))
            ->orderBy('name')->limit(15)->get();

        return response()->json($items->map(fn (Item $item) => [
            ...$item->only(['id', 'number', 'name', 'quantity', 'unit', 'is_container']),
            'kind' => $item->kind->value,
            'place' => Item::placeSummary($item->place()),
            // an issued loan takes more as rest from now on (Availability::forLoan())
            'check' => $availability->check($item, 1, $loan->status === LoanStatus::Issued ? now()->max($loan->pickup_at) : $loan->pickup_at, $loan->return_at, $loan),
        ]));
    }
}

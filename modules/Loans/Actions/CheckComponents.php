<?php

namespace Modules\Loans\Actions;

use App\Models\Item;
use App\Models\ItemComponent;
use App\Models\User;
use App\Support\Inventory\ItemComponents;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Enums\ReturnState;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanComponentCheck;
use Modules\Loans\Models\LoanItem;

/**
 * Components ("Bestandteile", documentation/LOANS.md#bestandteile) at the issue and the return.
 *
 * Single items and boxes: every component is ticked with what of it is missing. What is not ticked
 * when the row leaves or comes back counts as missing as a whole. The result becomes what is
 * missing at the item (item_components.missing); nothing missing makes it checked complete.
 * Something missing at the return that was there at the issue makes the row "unvollständig".
 *
 * Sets (bulk items whose unit "hat Bestandteile"): nothing is ticked at the issue; at the return
 * every component has "Es fehlen" for the sets that came back, added to what is missing over all
 * sets.
 */
class CheckComponents
{
    public function __construct(private readonly RecordDefect $recordDefect) {}

    /**
     * Store the ticks of a page: what is missing per component id, null takes the tick back.
     *
     * @param  array<int|string, int|string|null>  $missing
     *
     * @throws ValidationException
     */
    public function tick(User $actor, LoanItem $row, string $phase, array $missing): void
    {
        $components = $row->item->components()->get()->keyBy('id');
        if ($components->isEmpty()) {
            throw ValidationException::withMessages(['components' => "{$row->item->number} hat keine Bestandteile."]);
        }
        if ($row->isBulk() && $phase === LoanComponentCheck::ISSUE) {
            throw ValidationException::withMessages(['components' => 'Bestandteile eines Sets werden erst bei der Rückgabe gezählt.']);
        }

        DB::transaction(function () use ($actor, $row, $phase, $missing, $components) {
            foreach ($missing as $id => $value) {
                $component = $components->get((int) $id) ?? throw ValidationException::withMessages(['components' => 'Den Bestandteil gibt es nicht mehr. Lade die Seite neu.']);
                $query = $row->componentChecks()->where('phase', $phase)->where('item_component_id', $component->id);
                if ($value === null || $value === '') {
                    $query->delete();

                    continue;
                }
                $max = self::expected($row, $component);
                if ((int) $value < 0 || (int) $value > $max) {
                    throw ValidationException::withMessages(['components' => "Von {$component->name} können höchstens {$max} fehlen."]);
                }
                $row->componentChecks()->updateOrCreate(
                    ['phase' => $phase, 'item_component_id' => $component->id],
                    ['name' => $component->name, 'quantity' => $max, 'missing' => (int) $value, 'checked_by' => $actor->id, 'checked_at' => now()],
                );
            }
        });
    }

    /**
     * Pieces of a component the row stands for: its quantity, at a set the quantity in all sets of
     * the row (those that came back, if counted).
     */
    public static function expected(LoanItem $row, ItemComponent $component): int
    {
        return $row->isBulk() ? $component->quantity * (int) ($row->returned_quantity ?? $row->quantity) : $component->quantity;
    }

    /**
     * The row leaves: components not ticked are missing as a whole; the result is what is missing
     * at the item from now on. Sets are not checked at the issue.
     */
    public function settleIssue(LoanItem $row): void
    {
        if ($row->isBulk()) {
            return;
        }
        $checks = $this->settle($row, LoanComponentCheck::ISSUE);
        if ($checks->isEmpty()) {
            return;
        }
        $this->apply($row->item, $checks->mapWithKeys(fn (LoanComponentCheck $check) => [$check->item_component_id => $check->missing])->all());
    }

    /**
     * The row is booked as back (or inspected): what is missing goes to the item; what was there at
     * the issue and is missing now makes the row "unvollständig" (a defect of the loan). A row
     * missing as a whole brings no components back.
     *
     * @throws ValidationException
     */
    public function settleReturn(User $actor, Loan $loan, LoanItem $row): void
    {
        if ($row->return_state === ReturnState::Missing || $row->item->components()->doesntExist()) {
            return;
        }
        $item = $row->item;
        $lines = [];
        // returns of two loans of the same item (a set lent twice) must not overwrite what the other
        // added: lock the item before reading what is missing at it (call inside DB::transaction())
        Item::whereKey($item->id)->lockForUpdate()->first();
        $components = $item->components()->get();

        if ($row->isBulk()) {
            // sets: only what is entered counts, added to what was missing over all sets
            $checks = $row->componentChecks()->where('phase', LoanComponentCheck::RETURN)->where('missing', '>', 0)->get()->keyBy('item_component_id');
            $missing = [];
            foreach ($components as $component) {
                if ($check = $checks->get($component->id)) {
                    $missing[$component->id] = min($component->missing + $check->missing, ItemComponents::maxMissing($item, $component));
                    $lines[] = "{$check->missing} × {$component->name}";
                }
            }
            if ($missing !== []) {
                $this->apply($item, $missing);
            }
        } else {
            // a row without a check at the issue (issued before components were checked, or the
            // component added since) compares with what was known missing at the item, as the
            // return page shows it (LoanComponents::forReturn())
            $atIssue = $row->componentChecks()->where('phase', LoanComponentCheck::ISSUE)->pluck('missing', 'item_component_id');
            $known = $components->pluck('missing', 'id');
            $checks = $this->settle($row, LoanComponentCheck::RETURN);
            foreach ($checks as $check) {
                $more = $check->missing - (int) ($atIssue[$check->item_component_id] ?? $known[$check->item_component_id] ?? 0);
                if ($more > 0) {
                    $lines[] = "{$more} × {$check->name}";
                }
            }
            $this->apply($item, $checks->mapWithKeys(fn (LoanComponentCheck $check) => [$check->item_component_id => $check->missing])->all());
        }

        if ($lines === []) {
            return;
        }
        $text = 'Es fehlen '.implode(', ', $lines).'.';
        if ($row->return_state === null || $row->return_state === ReturnState::Ok) {
            $this->recordDefect->handle($actor, $loan, $item, ReturnState::Incomplete, $text, null, [], 'zurück aus');
            $row->forceFill(['return_state' => ReturnState::Incomplete, 'return_note' => $text]);
        } else {
            $row->return_note = trim("{$row->return_note} {$text}");
        }
        $row->save();
    }

    /**
     * Checks of a phase for every component of the item: a component without tick gets one that
     * misses it as a whole.
     *
     * @return Collection<int, LoanComponentCheck>
     */
    private function settle(LoanItem $row, string $phase): Collection
    {
        $checks = $row->componentChecks()->where('phase', $phase)->get()->keyBy('item_component_id');

        // in the order of the list; ticks of components that left the list meanwhile do not count
        return $row->item->components()->get()->map(fn (ItemComponent $component) => $checks->get($component->id) ?? $row->componentChecks()->create([
            'item_component_id' => $component->id,
            'phase' => $phase,
            'name' => $component->name,
            'quantity' => $component->quantity,
            'missing' => $component->quantity,
        ]))->values();
    }

    /**
     * What is missing per component id becomes what is missing at the item. A single item or box
     * with nothing missing any more is checked complete now, otherwise it is not complete.
     *
     * @param  array<int, int>  $missing
     */
    private function apply(Item $item, array $missing): void
    {
        foreach ($item->components()->get() as $component) {
            if (array_key_exists($component->id, $missing)) {
                $component->forceFill(['missing' => $missing[$component->id]])->save();
            }
        }
        if (! $item->isBulk()) {
            $complete = $item->components()->where('missing', '>', 0)->doesntExist();
            $item->forceFill(['components_checked_at' => $complete ? now() : null])->saveQuietly();
        }
    }
}

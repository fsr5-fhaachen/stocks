<?php

namespace Modules\Loans\Actions;

use App\Actions\Inventory\StockBook;
use App\Enums\ItemKind;
use App\Enums\RetireReason;
use App\Models\Item;
use App\Models\ItemUnit;
use App\Models\User;
use App\Support\Audit\AuditRecorder;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Support\Availability;

/**
 * Add, change and remove positions. A draft takes everything and shows the collisions; a confirmed
 * loan only takes what is free, so it never holds an item twice. An issued loan takes more until its
 * return time: what is added is rest, it reserves from now on and leaves with the next issue
 * ("Nachausgabe", material list "Nachtrag"); only the rest can be changed or removed there, what is
 * out only gets less by the return. Every change is written to the audit log of the loan.
 */
class ChangePositions
{
    public function __construct(private readonly Availability $availability, private readonly StockBook $stock, private readonly ReturnLoan $returnLoan) {}

    /**
     * Add an item or a box. A bulk item that is already a position gets the quantity added.
     *
     * @throws ValidationException
     */
    public function add(Loan $loan, Item $item, int $quantity = 1, ?string $source = null): LoanItem
    {
        $this->ensureChangeable($loan);
        // a bulk item: the place its pieces will leave from at the issue ("Einpacken" into a loan);
        // the loan only reserves, the pieces stay there until then
        if ($source !== null && $item->isBulk()) {
            StockBook::sourceOf($item, $source, 'from');
        }
        if ($problem = $this->availability->problemOf($item)) {
            throw ValidationException::withMessages(['item' => $problem]);
        }
        $quantity = $item->kind === ItemKind::Bulk ? $quantity : 1;

        return $this->reserving($loan, fn () => DB::transaction(function () use ($loan, $item, $quantity, $source) {
            // under the lock of the loan: a "Nachausgabe" or return running meanwhile is seen
            $this->lockLoan($loan);
            $positions = $loan->positions()->with('item')->get();
            foreach ($positions as $position) {
                if ($position->item->is_container && $item->isInside($position->item)) {
                    throw ValidationException::withMessages(['item' => "{$item->number} liegt in {$position->item->number}, die Box ist schon in der Buchung."]);
                }
                // the other way round: the box would bring a position along a second time
                if ($item->is_container && $position->item->isInside($item)) {
                    throw ValidationException::withMessages(['item' => "In {$item->number} liegt {$position->item->number}, das schon in der Buchung ist. Nimm es erst heraus, dann kommt es mit der Box."]);
                }
            }
            // a single piece that came back (partial return) may come again
            if ($item->kind !== ItemKind::Bulk && $positions->contains(fn (LoanItem $position) => $position->item_id === $item->id && $position->returned_at === null)) {
                throw ValidationException::withMessages(['item' => "{$item->number} ist schon in der Buchung."]);
            }

            // more pieces of a bulk item: a position not ticked at an issue grows; what is out or
            // ticked stays as it is and the new pieces become a position (rest) of their own
            $position = $positions->first(fn (LoanItem $position) => $position->item_id === $item->id && $position->issued_at === null && $position->checked_at === null)
                ?? $loan->loanItems()->make(['item_id' => $item->id, 'quantity' => 0]);
            $before = $position->exists ? self::describe($loan, $position) : null;
            $position->quantity += $quantity;
            if ($source !== null && $item->isBulk()) {
                $position->source_key = $source;
            }
            $this->ensureQuantity($item, $position->quantity);
            $position->save();
            $this->ensureFree($loan, $position);
            self::log($loan, $before, self::describe($loan, $position));

            return $position;
        }));
    }

    /**
     * Change the quantity of a bulk item.
     *
     * @throws ValidationException
     */
    public function setQuantity(Loan $loan, LoanItem $position, int $quantity): void
    {
        $this->ensureChangeable($loan, $position);
        $this->ensureQuantity($position->item, $quantity);

        $this->reserving($loan, fn () => DB::transaction(function () use ($loan, $position, $quantity) {
            $this->lockPosition($loan, $position);
            $before = self::describe($loan, $position);
            $position->update(['quantity' => $quantity]);
            $this->ensureFree($loan, $position);
            self::log($loan, $before, self::describe($loan, $position));
        }));
    }

    /**
     * Pieces of a bulk position used up or retired before the issue ("Verbraucht", "Ausmustern"
     * in the position list): they leave the inventory from the place the position takes them from,
     * and the position shrinks; at 0 it goes. Pieces already issued are counted at the return.
     * Only consumables can be used up (as ItemController::consume).
     *
     * @throws ValidationException
     */
    public function takeOff(User $actor, Loan $loan, LoanItem $position, int $quantity, RetireReason $reason, ?string $note = null): void
    {
        $this->ensureChangeable($loan, $position);
        if (! $position->isBulk() || $position->parent_id !== null || $position->issued_at !== null) {
            throw ValidationException::withMessages(['quantity' => 'Nur Stücke eines Mengenartikels, die noch nicht ausgegeben sind.']);
        }
        if ($quantity < 1 || $quantity > $position->quantity) {
            throw ValidationException::withMessages(['quantity' => "Die Menge muss zwischen 1 und {$position->quantity} liegen."]);
        }
        if ($reason === RetireReason::Consumed && ! ItemUnit::isConsumable($position->item->unit)) {
            throw ValidationException::withMessages(['reason' => 'Nur Verbrauchsartikel können als verbraucht ausgebucht werden.']);
        }

        DB::transaction(function () use ($actor, $loan, $position, $quantity, $reason, $note) {
            // a request sent twice must not take the pieces off twice: check the position again
            // under the lock of the loan
            $loan->lockForTask();
            $this->ensureChangeable($loan);
            $current = LoanItem::whereKey($position->id)->lockForUpdate()->first();
            if ($current === null || $current->issued_at !== null || $quantity > $current->quantity) {
                throw ValidationException::withMessages(['quantity' => 'Die Position hat sich inzwischen geändert. Lade die Seite neu.']);
            }
            $position->setRawAttributes($current->getAttributes(), true);
            $before = self::describe($loan, $position);
            $item = $position->item;
            $source = StockBook::sourceOf($item, $position->source_key, 'quantity');
            $this->stock->remove($actor, $item, $source, $quantity, $reason, trim("Aus {$loan->number}. ".(string) $note));
            $position->quantity -= $quantity;
            $position->quantity === 0 ? $position->delete() : $position->save();
            self::log($loan, $before, $position->quantity === 0 ? null : self::describe($loan, $position), "{$quantity} {$item->unit} als {$reason->label()} ausgebucht");
            // the last rest of a loan that is back otherwise
            $this->returnLoan->finishIfBack($loan);
        });
    }

    /**
     * A confirmed loan reserves what it takes: one change at a time (Availability::exclusively()).
     * A draft reserves nothing and needs no lock.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function reserving(Loan $loan, Closure $change): mixed
    {
        return in_array($loan->status, [LoanStatus::Confirmed, LoanStatus::Issued], true) ? Availability::exclusively($change) : $change();
    }

    /**
     * Take a position out of the loan. On an issued loan only a rest; once nothing else is out the
     * loan is back.
     *
     * @throws ValidationException
     */
    public function remove(Loan $loan, LoanItem $position): void
    {
        // removing reserves nothing: a rest goes after the return time as well
        $this->ensureChangeable($loan, $position, reserving: false);

        DB::transaction(function () use ($loan, $position) {
            $this->lockPosition($loan, $position, reserving: false);
            $before = self::describe($loan, $position);
            $position->delete();
            self::log($loan, $before, null);
            $this->returnLoan->finishIfBack($loan);
        });
    }

    /**
     * A draft and a confirmed loan change freely; an issued one only its rest, what reserves only
     * until its return time.
     *
     * @throws ValidationException
     */
    private function ensureChangeable(Loan $loan, ?LoanItem $position = null, bool $reserving = true): void
    {
        if ($loan->status->isOpen()) {
            return;
        }
        if ($loan->status !== LoanStatus::Issued) {
            throw ValidationException::withMessages(['item' => 'Die Positionen lassen sich nur bis zur Rückgabe ändern.']);
        }
        if ($reserving && $loan->return_at->isPast()) {
            throw ValidationException::withMessages(['item' => 'Der Rückgabetermin ist vorbei. Verlängere erst die Buchung.']);
        }
        if ($position !== null && ($position->issued_at !== null || $position->parent_id !== null)) {
            throw ValidationException::withMessages(['item' => 'Was ausgegeben ist, wird nur über die Rückgabe weniger.']);
        }
    }

    /**
     * Lock a loan that may be issued meanwhile and check it again. A draft is never issued.
     *
     * @throws ValidationException
     */
    private function lockLoan(Loan $loan, bool $reserving = true): void
    {
        if ($loan->status === LoanStatus::Draft) {
            return;
        }
        $loan->lockForTask();
        $this->ensureChangeable($loan, reserving: $reserving);
    }

    /**
     * Lock the loan and read the position again: a position that left with an issue meanwhile is
     * no longer changed here.
     *
     * @throws ValidationException
     */
    private function lockPosition(Loan $loan, LoanItem $position, bool $reserving = true): void
    {
        $this->lockLoan($loan, $reserving);
        if ($loan->status === LoanStatus::Draft) {
            return;
        }
        $current = LoanItem::whereKey($position->id)->lockForUpdate()->first();
        if ($current === null || $current->issued_at !== null) {
            throw ValidationException::withMessages(['item' => 'Die Position wurde inzwischen ausgegeben. Lade die Seite neu.']);
        }
        $this->ensureChangeable($loan, $current, $reserving);
        $position->setRawAttributes($current->getAttributes(), true);
    }

    /**
     * A position as it appears in the audit log of the loan, e.g. "MA-0003 Gaffa-Tape, 6 Rollen (Rest)".
     */
    public static function describe(Loan $loan, LoanItem $position): string
    {
        $item = $position->item;
        $quantity = $item->isBulk() ? ", {$position->quantity} {$item->unit}" : '';
        $rest = $loan->status === LoanStatus::Issued && $position->issued_at === null ? ' (Rest)' : '';

        return "{$item->number} {$item->name}{$quantity}{$rest}";
    }

    /**
     * Write a change of a position to the audit log of the loan (field "Positionen").
     */
    public static function log(Loan $loan, ?string $before, ?string $after, ?string $note = null): void
    {
        $after = $note !== null && $after !== null ? "{$after}; {$note}" : ($after ?? $note);
        AuditRecorder::record($loan, 'updated', ['positions' => $before], ['positions' => $after]);
    }

    /**
     * @throws ValidationException
     */
    private function ensureQuantity(Item $item, int $quantity): void
    {
        if ($item->kind === ItemKind::Bulk && ($quantity < 1 || $quantity > $item->quantity)) {
            throw ValidationException::withMessages(['quantity' => "Die Menge muss zwischen 1 und {$item->quantity} liegen."]);
        }
    }

    /**
     * A confirmed loan only takes what is free in its time, an issued one from now on.
     *
     * @throws ValidationException
     */
    private function ensureFree(Loan $loan, LoanItem $position): void
    {
        if (! in_array($loan->status, [LoanStatus::Confirmed, LoanStatus::Issued], true)) {
            return;
        }

        // the rest of an issued loan reserves from now on (its time has begun)
        $from = $loan->status === LoanStatus::Issued ? now()->max($loan->pickup_at) : $loan->pickup_at;
        // the loan itself is left out of the check: on an issued loan its pieces that are out (and
        // its other rests) still count
        $held = $loan->status === LoanStatus::Issued ? $this->availability->heldBy($loan, $position->item, $position->id) : 0;
        $check = $this->availability->check($position->item, $position->quantity + $held, $from, $loan->return_at, $loan);
        if ($check['blocked']) {
            throw ValidationException::withMessages(['item' => $this->availability->message($position->item, $check)]);
        }
    }
}

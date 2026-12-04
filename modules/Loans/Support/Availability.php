<?php

namespace Modules\Loans\Support;

use App\Enums\ItemKind;
use App\Models\Item;
use App\Models\ItemStock;
use App\Support\Settings;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanItem;

/**
 * Whether an item is free for a time.
 *
 * An item is taken in a time if a confirmed or issued loan holds it in an overlapping time:
 * - directly, or through a box it lies in (a booked box takes its whole contents),
 * - a bulk item counts its quantity: free is the stock minus the quantities of overlapping loans
 *   and minus the pieces still missing after a return (a bulk item is never split for a loan);
 *   its pieces lying in a booked box count as taken from the confirmation on (until the issue
 *   gives the box rows of its contents, which then count instead),
 * - an overdue loan holds its items until they are back, so it overlaps every later time,
 * - between two loans the setting "loans.buffer_hours" stays free.
 *
 * Drafts reserve nothing; they are reported as "Vormerkung". A box whose single item is booked
 * elsewhere can be booked with a hint (it is incomplete then, "incomplete" in the check; the
 * catalog treats such a box as taken).
 */
class Availability
{
    /**
     * Tries to find the next free time.
     */
    private const NEXT_FREE_TRIES = 10;

    /**
     * Seconds a change waits for another one that reserves at the same time.
     */
    private const LOCK_WAIT = 10;

    public function __construct(private readonly Settings $settings) {}

    /**
     * Run a change that checks and then reserves (confirm, add a position, new time, extend,
     * early pickup) one at a time, so two of them can not both see an item as free. A cache lock
     * instead of row locks, because two drafts for the same item share no row.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     *
     * @throws ValidationException
     */
    public static function exclusively(Closure $change): mixed
    {
        try {
            return Cache::lock('loans:reserve', self::LOCK_WAIT * 2)->block(self::LOCK_WAIT, $change);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['loan' => 'Gerade wird eine andere Buchung gespeichert. Bitte versuche es gleich noch einmal.']);
        }
    }

    /**
     * Check every position of a loan for its time; of an issued loan its rest, from now on.
     *
     * @return array<int, array{problem: string|null, conflicts: list<array<string, mixed>>, drafts: list<array<string, mixed>>, hints: list<string>, free: int|null, next_free: string|null, blocked: bool, incomplete: bool}> by loan item id
     */
    public function forLoan(Loan $loan): array
    {
        // an issued loan: only its rest, which reserves from now on
        $issued = $loan->status === LoanStatus::Issued;
        $from = $issued ? now()->max($loan->pickup_at) : $loan->pickup_at;
        $result = [];
        foreach ($loan->positions()->when($issued, fn ($query) => $query->whereNull('issued_at'))->with('item.condition')->get() as $position) {
            $held = $issued ? $this->heldBy($loan, $position->item, $position->id) : 0;
            $result[$position->id] = $this->check($position->item, $position->quantity + $held, $from, $loan->return_at, $loan);
        }

        return $result;
    }

    /**
     * Pieces of a bulk item an issued loan holds beside one of its positions: what is out and not
     * back (in boxes too) and its other rests. check() leaves the loan out, so a rest adds these.
     */
    public function heldBy(Loan $loan, Item $item, ?int $exceptRowId = null): int
    {
        if (! $item->isBulk()) {
            return 0;
        }

        return (int) $loan->loanItems()->where('item_id', $item->id)->whereNull('returned_at')
            ->when($exceptRowId, fn ($query) => $query->whereKeyNot($exceptRowId))->sum('quantity');
    }

    /**
     * Check if all positions of a loan are free; the messages of those that are not. With
     * $positions only those (e.g. what leaves at an early pickup).
     *
     * @param  EloquentCollection<int, LoanItem>|null  $positions
     * @return list<string>
     */
    public function problems(Loan $loan, ?Carbon $from = null, ?Carbon $to = null, ?EloquentCollection $positions = null): array
    {
        $messages = [];
        $positions = $positions?->load('item.condition') ?? $loan->positions()->with('item.condition')->whereNull('returned_at')->get();
        foreach ($positions as $position) {
            $check = $this->check($position->item, $position->quantity, $from ?? $loan->pickup_at, $to ?? $loan->return_at, $loan);
            if ($check['blocked']) {
                $messages[] = $this->message($position->item, $check);
            }
        }

        return $messages;
    }

    /**
     * Check an item for a time.
     *
     * "blocked" is true if the item can not be lent: not lendable at all ("problem"), held by another
     * loan ("conflicts"), or not enough of a bulk item left ("free"). "next_free" is the next start
     * time at which the same duration is free (null if unknown, e.g. while an overdue loan holds it).
     * "incomplete" is true for a box of which something is booked elsewhere in the time.
     *
     * @param  Loan|null  $except  loan whose own positions do not count
     * @return array{problem: string|null, conflicts: list<array<string, mixed>>, drafts: list<array<string, mixed>>, hints: list<string>, free: int|null, next_free: string|null, blocked: bool, incomplete: bool}
     */
    public function check(Item $item, int $quantity, Carbon $from, Carbon $to, ?Loan $except = null): array
    {
        $problem = $this->problemOf($item);
        [$conflicts, $free] = $this->conflicts($item, $from, $to, $except);
        $blocked = $problem !== null || ! $this->isFree($item, $quantity, $conflicts, $free);
        $bookedContents = $this->bookedContents($item, $from, $to, $except);

        return [
            'problem' => $problem,
            'conflicts' => collect($conflicts)->pluck('loan')->unique('id')->values()->all(),
            'drafts' => $this->drafts($item, $from, $to, $except),
            'hints' => $this->hints($item, $from, $to, $except, $bookedContents),
            'free' => $item->kind === ItemKind::Bulk ? max(0, $free) : null,
            'next_free' => $blocked && $problem === null ? $this->nextFree($item, $quantity, $from, $to, $except)?->toIso8601String() : null,
            'blocked' => $blocked,
            'incomplete' => $bookedContents->isNotEmpty(),
        ];
    }

    /**
     * A sentence for a blocked item, e.g. for the error when confirming.
     *
     * @param  array{problem: string|null, conflicts: list<array<string, mixed>>, free: int|null}  $check
     */
    public function message(Item $item, array $check): string
    {
        if ($check['problem'] !== null) {
            return $check['problem'];
        }
        $others = implode(', ', array_column($check['conflicts'], 'number'));

        return $check['free'] !== null
            ? "Von {$item->number} {$item->name} sind in dieser Zeit nur {$check['free']} {$item->unit} frei ({$others})."
            : "{$item->number} {$item->name} ist in dieser Zeit schon gebucht ({$others}).";
    }

    /**
     * Why an item can not be lent at all: retired or in a condition that counts as damage.
     */
    public function problemOf(Item $item): ?string
    {
        $missing = LoanItem::where('missing_item_id', $item->id)->stillMissing()->with('loan')->first();

        return match (true) {
            $item->isRetired() => "{$item->number} ist ausgemustert und lässt sich nicht verleihen.",
            $item->condition->is_defect => "{$item->number} ist {$item->condition->name} und lässt sich nicht verleihen.",
            $missing !== null => "{$item->number} wird seit {$missing->loan->number} vermisst und lässt sich nicht verleihen.",
            default => null,
        };
    }

    /**
     * Rows of other reserving loans that hold the item in the time, and how much of a bulk item is
     * left. A row holds the item if it is the item, or a box the item lies in.
     *
     * @return array{0: list<array{row: LoanItem, loan: array<string, mixed>}>, 1: int}
     */
    private function conflicts(Item $item, Carbon $from, Carbon $to, ?Loan $except): array
    {
        $boxIds = $this->boxesAround($item);
        $rows = $this->overlapping(LoanStatus::reserving(), $from, $to, $except)
            ->where(fn (Builder $query) => $query
                ->where('loan_items.item_id', $item->id)
                // a box that is out holds what lies in it, unless its row came back already
                // (partial return of the contents)
                ->orWhere(fn (Builder $query) => $query->whereIn('loan_items.item_id', $boxIds)
                    ->whereNotExists(fn ($back) => $back->selectRaw('1')->from('loan_items as back')
                        ->whereColumn('back.loan_id', 'loan_items.loan_id')
                        ->where('back.item_id', $item->id)
                        ->whereNotNull('back.returned_at'))))
            ->get();

        $conflicts = $rows->map(fn (LoanItem $row) => ['row' => $row, 'loan' => $this->loanSummary($row->loan)])->unique(fn (array $conflict) => $conflict['row']->id)->values()->all();

        if ($item->kind !== ItemKind::Bulk) {
            return [$conflicts, 0];
        }

        // the stock holds what is out too (it is in the rows of the overlapping loans); pieces still
        // missing after a return are not there
        $missing = LoanItem::where('item_id', $item->id)->stillMissing()->sum('missing_quantity');
        $booked = $rows->where('item_id', $item->id)->sum('quantity');
        [$inBoxes, $boxRows] = $this->stockInBookedBoxes($item, $from, $to, $except);
        $conflicts = [...$conflicts, ...$boxRows];

        return [$conflicts, $item->quantity - (int) $missing - (int) $booked - $inBoxes];
    }

    /**
     * Pieces of a bulk item that lie in boxes (also boxes in boxes) booked by other reserving
     * loans in the time, and those rows (marked "stock", they take a quantity, not the item). A
     * loan that already has the contents of its box as rows of the bulk item (child rows after
     * "Vorbereiten") counts through those rows instead; a position of its own beside the box does
     * not stop the box from counting.
     *
     * @return array{0: int, 1: list<array{row: LoanItem, loan: array<string, mixed>, stock: true}>}
     */
    private function stockInBookedBoxes(Item $item, Carbon $from, Carbon $to, ?Loan $except): array
    {
        $stocks = ItemStock::where('item_id', $item->id)->whereNotNull('container_id')->where('quantity', '>', 0)->get(['id', 'container_id', 'quantity']);
        if ($stocks->isEmpty()) {
            return [0, []];
        }

        // every box a stock lies in, with the boxes around it
        $boxes = Item::whereIn('id', $stocks->pluck('container_id')->unique())->get(['id', 'container_id']);
        $around = $this->boxesAroundAll($boxes);
        $chains = $stocks->mapWithKeys(fn (ItemStock $stock) => [$stock->id => [$stock->container_id, ...($around[$stock->container_id] ?? [])]]);

        $rows = $this->overlapping(LoanStatus::reserving(), $from, $to, $except)
            ->whereIn('loan_items.item_id', $chains->flatten()->unique()->values()->all())
            ->whereNotExists(fn ($own) => $own->selectRaw('1')->from('loan_items as own')
                ->whereColumn('own.loan_id', 'loan_items.loan_id')
                ->where('own.item_id', $item->id)
                ->whereNotNull('own.parent_id'))
            ->get();

        $taken = 0;
        $conflicts = [];
        foreach ($rows->groupBy('loan_id') as $loanRows) {
            $boxIds = $loanRows->pluck('item_id')->all();
            $quantity = $stocks->filter(fn (ItemStock $stock) => array_intersect($chains[$stock->id], $boxIds) !== [])->sum('quantity');
            if ($quantity > 0) {
                $taken += $quantity;
                $conflicts[] = ['row' => $loanRows->first(), 'loan' => $this->loanSummary($loanRows->first()->loan), 'stock' => true];
            }
        }

        return [$taken, $conflicts];
    }

    /**
     * Check if the item is free despite the conflicts: a bulk item if enough is left, unless a row
     * holds it as a whole (a box around it).
     *
     * @param  list<array{row: LoanItem}>  $conflicts
     */
    private function isFree(Item $item, int $quantity, array $conflicts, int $free): bool
    {
        if ($item->kind !== ItemKind::Bulk) {
            return $conflicts === [];
        }

        foreach ($conflicts as $conflict) {
            if ($conflict['row']->item_id !== $item->id && ! ($conflict['stock'] ?? false)) {
                return false;
            }
        }

        return $free >= $quantity;
    }

    /**
     * Drafts that note the item (or a box around it) for an overlapping time.
     *
     * @return list<array<string, mixed>>
     */
    private function drafts(Item $item, Carbon $from, Carbon $to, ?Loan $except): array
    {
        return $this->overlapping([LoanStatus::Draft], $from, $to, $except)
            ->where(fn (Builder $query) => $query->where('loan_items.item_id', $item->id)->orWhereIn('loan_items.item_id', $this->boxesAround($item)))
            ->get()
            ->map(fn (LoanItem $row) => [...$this->loanSummary($row->loan), 'created_by' => $row->loan->creator?->name])
            ->unique('id')->values()->all();
    }

    /**
     * Hints that do not block: items of the box booked elsewhere (the box is incomplete then), and
     * a box that came back unchecked.
     *
     * @return list<string>
     */
    private function hints(Item $item, Carbon $from, Carbon $to, ?Loan $except, Collection $bookedContents): array
    {
        $hints = [];
        foreach ($bookedContents as $row) {
            $hints[] = "Unvollständig: {$row->item->number} {$row->item->name} aus der Box ist in {$row->loan->number} gebucht.";
        }

        $unchecked = LoanItem::where('item_id', $item->id)->whereNotNull('returned_at')->whereNull('inspected_at')->with('loan')->first();
        if ($unchecked) {
            $hints[] = "Ungeprüft zurück aus {$unchecked->loan->number}; der Inhalt ist noch nicht kontrolliert.";
        }

        return $hints;
    }

    /**
     * Rows of other reserving loans that hold something of a box (boxes in it included) in the
     * time; empty for an item that is no box.
     *
     * @return Collection<int, LoanItem>
     */
    private function bookedContents(Item $item, Carbon $from, Carbon $to, ?Loan $except): Collection
    {
        $contents = $item->is_container ? $this->contentsOf($item) : [];

        return $contents === [] ? collect() : $this->overlapping(LoanStatus::reserving(), $from, $to, $except)->whereIn('loan_items.item_id', $contents)->with('item')->get();
    }

    /**
     * Next start time at which the item is free for the same duration, null if none is found.
     */
    private function nextFree(Item $item, int $quantity, Carbon $from, Carbon $to, ?Loan $except): ?Carbon
    {
        $duration = $from->diffInSeconds($to);
        $start = $from->copy();

        for ($try = 0; $try < self::NEXT_FREE_TRIES; $try++) {
            [$conflicts, $free] = $this->conflicts($item, $start, $start->copy()->addSeconds($duration), $except);
            if ($this->isFree($item, $quantity, $conflicts, $free)) {
                return $start;
            }

            $ends = array_map(fn (array $conflict) => $conflict['row']->loan->isOverdue() ? null : $conflict['row']->loan->return_at, $conflicts);
            // an overdue loan holds the item until it is back, and without loans in the way
            // (not enough stock at all) waiting does not help: no date can be named
            if ($ends === [] || in_array(null, $ends, true)) {
                return null;
            }
            $start = Carbon::createFromTimestamp(max(array_map(fn (Carbon $end) => $end->getTimestamp(), $ends)), config('app.timezone'))->addHours($this->buffer());
        }

        return null;
    }

    /**
     * Rows of loans in the given statuses that overlap the time, without the rows that are back.
     *
     * @param  list<LoanStatus>  $statuses
     * @return Builder<LoanItem>
     */
    private function overlapping(array $statuses, Carbon $from, Carbon $to, ?Loan $except): Builder
    {
        $buffer = $this->buffer();

        return LoanItem::query()
            ->select('loan_items.*')
            ->join('loans', 'loans.id', '=', 'loan_items.loan_id')
            ->whereIn('loans.status', $statuses)
            ->whereNull('loan_items.returned_at')
            ->when($except, fn (Builder $query) => $query->where('loans.id', '!=', $except->id))
            ->where('loans.pickup_at', '<', $to->copy()->addHours($buffer))
            ->where(fn (Builder $query) => $query
                ->where('loans.return_at', '>', $from->copy()->subHours($buffer))
                // overdue loans hold what is out until it is back; a rest that never left is free
                ->orWhere(fn (Builder $query) => $query->where('loans.status', LoanStatus::Issued)->where('loans.return_at', '<', now())->whereNotNull('loan_items.issued_at')))
            ->with('loan.creator', 'loan.responsible', 'loan.responsibleUser', 'loan.borrower');
    }

    /**
     * Ids of the boxes the item lies in, the innermost first.
     *
     * @return list<int>
     */
    public function boxesAround(Item $item): array
    {
        return $this->boxesAroundAll(collect([$item]))[$item->id];
    }

    /**
     * Ids of the boxes around each item, the innermost first, with one query per box level.
     *
     * @param  Collection<int, Item>  $items
     * @return array<int, list<int>>
     */
    public function boxesAroundAll(Collection $items): array
    {
        $containerOf = $items->pluck('container_id', 'id')->all();
        // the limit only protects against broken data
        for ($depth = 0; $depth < 20; $depth++) {
            $unknown = array_diff(array_filter($containerOf), array_keys($containerOf));
            if ($unknown === []) {
                break;
            }
            $containerOf += Item::whereIn('id', $unknown)->pluck('container_id', 'id')->all();
        }

        $boxes = [];
        foreach ($items as $item) {
            $boxes[$item->id] = [];
            for ($id = $containerOf[$item->id] ?? null, $depth = 0; $id !== null && $depth < 20; $depth++) {
                $boxes[$item->id][] = $id;
                $id = $containerOf[$id] ?? null;
            }
        }

        return $boxes;
    }

    /**
     * Ids of everything in a box, boxes in it included.
     *
     * @return list<int>
     */
    public function contentsOf(Item $box): array
    {
        $ids = [];
        $level = [$box->id];
        for ($depth = 0; $level !== [] && $depth < 20; $depth++) {
            $level = Item::whereIn('container_id', $level)->active()->pluck('id')->all();
            $ids = [...$ids, ...$level];
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function loanSummary(Loan $loan): array
    {
        return $loan->only(['id', 'number']) + [
            'title' => $loan->title(),
            'pickup_at' => $loan->pickup_at->toIso8601String(),
            'return_at' => $loan->return_at->toIso8601String(),
            'overdue' => $loan->isOverdue(),
        ];
    }

    /**
     * Hours that stay free between two loans.
     */
    private function buffer(): int
    {
        return (int) $this->settings->get('loans.buffer_hours', 0);
    }
}

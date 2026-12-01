<?php

namespace Modules\Loans\Actions;

use App\Actions\Inventory\MoveItem;
use App\Actions\Inventory\RetireItem;
use App\Actions\Inventory\StockBook;
use App\Enums\MovementType;
use App\Enums\RetireReason;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemMovement;
use App\Models\ItemUnit;
use App\Models\User;
use App\Support\Inventory\CodeLookup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Enums\DocumentType;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Enums\ReturnState;
use Modules\Loans\Enums\SignatureRole;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanComponentCheck;
use Modules\Loans\Models\LoanExtensionRequest;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Models\LoanMessage;
use Modules\Loans\Notifications\DefectReported;
use Modules\Loans\Notifications\LoanReturned;
use Modules\Loans\Support\LoanDocuments;
use Modules\Loans\Support\LoanNotifier;
use Modules\Loans\Support\SignatureInput;
use Modules\Loans\Support\Snapshot;

/**
 * The return of an issued loan and the later inspection of what came back unchecked. Like the
 * issue, the state is kept on the server until it is booked:
 *
 * 1. check() ticks a row off (scan or by hand), a box with its contents (not for boxes that came
 *    back unchecked before); defect() marks a row as missing, damaged, dirty or incomplete;
 *    components() ticks the components of a row (CheckComponents: what is not ticked is missing,
 *    something missing makes the row "unvollständig" when it is booked),
 * 2. complete() books the handled rows with a receipt and the signatures; what is not back yet keeps
 *    the loan issued (partial return, every part gets its own receipt),
 * 3. acceptUnchecked() books everything at once without checking: the time stops, the loan waits
 *    for the inspection ("Prüfung offen"),
 * 4. completeInspection() closes the inspection; every row of it must be handled one by one.
 *
 * Mode "inspect" works on the rows that came back unchecked, mode "return" on the rows still out.
 * The borrower gets every receipt by mail, and a message when a defect was found.
 */
class ReturnLoan
{
    public function __construct(
        private readonly CodeLookup $codes,
        private readonly MoveItem $moveItem,
        private readonly RetireItem $retireItem,
        private readonly StockBook $stock,
        private readonly RecordDefect $recordDefect,
        private readonly LoanDocuments $documents,
        private readonly LoanNotifier $notifier,
        private readonly CheckComponents $components,
    ) {}

    /**
     * Rows the mode works on: still out (return) or back but unchecked (inspect). The rest of a
     * partial issue never left and is not part of the return.
     *
     * @return Collection<int, LoanItem>
     */
    public function rows(Loan $loan, bool $inspect): Collection
    {
        $query = $loan->loanItems()->with(['item.condition', 'item.components', 'parent', 'componentChecks']);

        return $inspect
            ? $query->whereNotNull('returned_at')->whereNull('inspected_at')->get()
            : $query->whereNotNull('issued_at')->whereNull('returned_at')->get();
    }

    /**
     * Tick a row off by a scanned code or by hand. A bulk item gets the counted quantity; less than
     * lent is "missing", except for consumables (used up, booked out at the end). Ticking a ticked
     * row again takes a changed count. $quantities are the counts of bulk rows in a ticked box,
     * $consumedQuantities how many of its consumables were used up.
     *
     * @param  array<int, int>  $quantities  counted quantity by row id
     * @param  array<int, int>  $consumedQuantities  used up pieces of consumables by row id
     *
     * @throws ValidationException
     */
    public function check(User $actor, Loan $loan, bool $inspect, ?string $code, ?int $rowId, ?int $quantity = null, array $quantities = [], ?int $consumed = null, array $consumedQuantities = []): LoanItem
    {
        $this->ensureMode($loan, $inspect);
        $rows = $this->rows($loan, $inspect);
        $row = $rowId ? $rows->firstWhere('id', $rowId) : $this->rowOf($rows, (string) $code);
        if ($row === null) {
            throw ValidationException::withMessages(['code' => $rowId ? 'Die Position ist hier nicht offen.' : "{$code} gehört nicht zu dem, was von {$loan->number} noch offen ist."]);
        }

        $fill = ['return_checked_at' => now(), 'return_checked_by' => $actor->id, 'return_checked_by_scan' => $rowId === null];
        // a wrong count in the box leaves nothing ticked
        DB::transaction(function () use ($row, $fill, $quantity, $inspect, $quantities, $consumed, $consumedQuantities) {
            $row->forceFill([...$fill, ...$this->counted($row, $quantity, $consumed)])->save();
            $this->tickAlong($row, $fill, $inspect, $quantities, $consumedQuantities);
        });

        return $row;
    }

    /**
     * Fields of a counted bulk row: the quantity back, for consumables how many were used up
     * ($consumed, by default all that did not come back), and "missing" for the rest.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function counted(LoanItem $row, ?int $quantity, ?int $consumed = null): array
    {
        if (! $row->isBulk()) {
            return [];
        }
        $quantity ??= $row->quantity;
        if ($quantity < 0 || $quantity > $row->quantity) {
            throw ValidationException::withMessages(['quantity' => "Die Menge von {$row->item->number} muss zwischen 0 und {$row->quantity} liegen."]);
        }
        $short = $row->quantity - $quantity;
        $fields = ['returned_quantity' => $quantity, 'consumed_quantity' => null];
        if (ItemUnit::isConsumable($row->item->unit)) {
            $consumed ??= $short;
            if ($consumed < 0 || $consumed > $short) {
                throw ValidationException::withMessages(['consumed' => "Verbraucht sein können von {$row->item->number} höchstens {$short} {$row->item->unit}."]);
            }
            $fields['consumed_quantity'] = $consumed;
            $short -= $consumed;
        }
        if ($short > 0) {
            return [...$fields, 'return_state' => ReturnState::Missing, 'return_note' => "{$short} {$row->item->unit} fehlen."];
        }

        return $row->return_state === ReturnState::Missing
            ? [...$fields, 'return_state' => null, 'return_note' => null]
            : $fields;
    }

    /**
     * Mark a row as missing, damaged or dirty, with note and photos. "Damaged" changes the
     * condition of the item (with the loan linked); "dirty" adds an entry with the photos to its
     * history without changing the condition.
     *
     * @param  list<UploadedFile>  $photos
     *
     * @throws ValidationException
     */
    public function defect(User $actor, Loan $loan, bool $inspect, LoanItem $row, ReturnState $state, string $note, ?ItemCondition $condition, array $photos, ?int $quantity = null, ?int $consumed = null): void
    {
        $this->ensureMode($loan, $inspect);
        $this->ensureInScope($loan, $inspect, $row);
        // damaged or dirty: the count of a bulk row counts, pieces short stay in the note; a row
        // missing as a whole: nothing came back and nothing counts as used up
        $counted = $row->isBulk() && $state !== ReturnState::Missing ? $this->counted($row, $quantity ?? $row->returned_quantity, $consumed ?? $row->consumed_quantity) : null;
        $returned = $state === ReturnState::Missing ? ($row->isBulk() ? 0 : null) : ($counted['returned_quantity'] ?? null);
        $consumedPieces = $state === ReturnState::Missing ? ($row->isBulk() && ItemUnit::isConsumable($row->item->unit) ? 0 : null) : ($counted['consumed_quantity'] ?? null);
        if ($row->isBulk() && $state !== ReturnState::Missing && ($missing = $row->quantity - $returned - (int) $consumedPieces) > 0) {
            $note .= ' '.$missing." {$row->item->unit} fehlen.";
        }
        $item = $row->item;

        DB::transaction(function () use ($actor, $loan, $row, $state, $note, $condition, $photos, $item, $returned, $consumedPieces) {
            $this->recordDefect->handle($actor, $loan, $item, $state, $note, $condition, $photos, 'zurück aus');

            $row->forceFill([
                'return_state' => $state,
                'return_note' => $note,
                'return_checked_at' => $row->return_checked_at ?? now(),
                'return_checked_by' => $actor->id,
                'returned_quantity' => $returned,
                'consumed_quantity' => $consumedPieces,
            ])->save();
        });
    }

    /**
     * Tick the components ("Bestandteile") of a row: at a single item or box what of a component is
     * missing, at a set what is missing in the sets that came back; null takes it back.
     *
     * @param  array<int|string, int|string|null>  $missing
     *
     * @throws ValidationException
     */
    public function components(User $actor, Loan $loan, bool $inspect, LoanItem $row, array $missing): void
    {
        $this->ensureMode($loan, $inspect);
        $this->ensureInScope($loan, $inspect, $row);
        $this->components->tick($actor, $row, LoanComponentCheck::RETURN, $missing);
    }

    /**
     * Take the tick and the marks of a row back. A changed condition stays changed.
     *
     * @throws ValidationException
     */
    public function reset(Loan $loan, bool $inspect, LoanItem $row): void
    {
        $this->ensureMode($loan, $inspect);
        $this->ensureInScope($loan, $inspect, $row);
        $reset = ['return_checked_at' => null, 'return_checked_by' => null, 'return_checked_by_scan' => false, 'returned_quantity' => null, 'consumed_quantity' => null, 'return_state' => null, 'return_note' => null];
        $row->forceFill($reset)->save();

        // the contents of a box go back with it; a box with a row taken back is not complete
        $loan->loanItems()->whereIn('id', $row->descendantIds())->whereNull('returned_at')->update($reset);
        for ($parent = $row->parent; $parent !== null; $parent = $parent->parent) {
            if ($parent->return_state === null) {
                $parent->forceFill(['return_checked_at' => null, 'return_checked_by' => null, 'return_checked_by_scan' => false])->save();
            }
        }
    }

    /**
     * A ticked box takes its contents along (not in the inspection and not for a box that came back
     * unchecked before: those rows are ticked one by one), and a box whose rows are all handled is
     * ticked itself. Bulk rows in the box take their count from $quantities, else the full quantity;
     * consumables how many were used up from $consumedQuantities, else all that did not come back.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<int, int>  $quantities  counted quantity by row id
     * @param  array<int, int>  $consumedQuantities  used up pieces of consumables by row id
     */
    private function tickAlong(LoanItem $row, array $fields, bool $inspect, array $quantities, array $consumedQuantities = []): void
    {
        $scope = fn () => $row->loan->loanItems()->where(fn ($query) => $inspect ? $query->whereNotNull('returned_at')->whereNull('inspected_at') : $query->whereNull('returned_at'));

        if (! $inspect && ! $row->isUncheckedBox()) {
            foreach ($scope()->whereIn('id', $row->descendantIds())->whereNull('return_checked_at')->whereNull('return_state')->with('item')->get() as $child) {
                $child->forceFill([...$fields, ...$this->counted($child, $quantities[$child->id] ?? null, $consumedQuantities[$child->id] ?? null)])->save();
            }
        }

        for ($parent = $row->parent; $parent !== null && ! $parent->isReturnHandled(); $parent = $parent->parent) {
            $open = $scope()->where('parent_id', $parent->id)->whereNull('return_checked_at')->whereNull('return_state')->exists();
            if ($open) {
                break;
            }
            $parent->forceFill($fields)->save();
        }
    }

    /**
     * Book the handled rows as back, with receipt and signatures.
     *
     * @param  array<string, string|null>  $signatures  png data uris by role (returner, receiver)
     *
     * @throws ValidationException
     */
    public function complete(User $actor, Loan $loan, array $signatures, bool $onPaper, string $returner, ?string $device): void
    {
        $this->ensureMode($loan, false);
        $rows = $this->rows($loan, false)->filter(fn (LoanItem $row) => $row->isReturnHandled());
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['loan' => 'Noch nichts abgehakt.']);
        }
        $this->book($actor, $loan, $rows, $signatures, $onPaper, $returner, $device);
    }

    /**
     * Accept everything that is still out without checking it ("ungeprüft, Mängel vorbehalten").
     * Rows already handled are booked as they are, the others wait for the inspection.
     *
     * @param  array<string, string|null>  $signatures
     *
     * @throws ValidationException
     */
    public function acceptUnchecked(User $actor, Loan $loan, array $signatures, bool $onPaper, string $returner, ?string $device): void
    {
        $this->ensureMode($loan, false);
        $this->book($actor, $loan, $this->rows($loan, false), $signatures, $onPaper, $returner, $device);
    }

    /**
     * Finish the inspection of what came back unchecked. Every row must be handled.
     *
     * @throws ValidationException
     */
    public function completeInspection(User $actor, Loan $loan): void
    {
        $this->ensureMode($loan, true);

        DB::transaction(function () use ($actor, $loan) {
            // locked and checked again, so a second tap does nothing
            $loan->lockForTask();
            $this->ensureMode($loan, true);
            $rows = $this->rows($loan, true);
            $open = $rows->reject(fn (LoanItem $row) => $row->isReturnHandled());
            if ($open->isNotEmpty()) {
                throw ValidationException::withMessages(['loan' => 'Noch nicht geprüft: '.$open->map(fn (LoanItem $row) => $row->item->number)->implode(', ').'.']);
            }

            foreach ($rows as $row) {
                $this->components->settleReturn($actor, $loan, $row);
                $row->forceFill(['inspected_at' => now(), 'inspected_by' => $actor->id])->save();
                $this->bookItem($actor, $loan, $row, false);
            }
            $this->finish($loan);
            $this->reportDefects($loan, $rows);
        });
    }

    /**
     * Close the defects of a loan with a note (e.g. "Ersatz bezahlt"). What is still missing then is
     * retired as lost.
     *
     * @throws ValidationException
     */
    public function closeDefects(User $actor, Loan $loan, string $note): void
    {
        DB::transaction(function () use ($actor, $loan, $note) {
            $loan->lockForTask();
            if ($loan->status !== LoanStatus::ClosedWithDefects || $loan->defects_closed_at !== null) {
                throw ValidationException::withMessages(['loan' => 'Die Buchung hat keine offenen Mängel.']);
            }

            // what is still missing is written off as lost; the row first, so the missing pieces of
            // a bulk item no longer count as away and can be taken off its stock
            foreach ($loan->loanItems()->stillMissing()->with('missingItem', 'item')->get() as $row) {
                $row->forceFill(['missing_resolution' => 'lost', 'missing_resolved_at' => now()])->save();
                // missing pieces of a bulk item lie at no place: they leave the stock directly
                $row->missing_quantity > 0
                    ? $this->stock->remove($actor, $row->item->refresh(), false, min($row->missing_quantity, $row->item->quantity), RetireReason::Lost, "Verloren nach {$loan->number}. {$note}")
                    : $this->retireItem->handle($actor, $row->missingItem, RetireReason::Lost, "Verloren nach {$loan->number}. {$note}");
            }
            $loan->forceFill(['defects_closed_at' => now(), 'defects_note' => $note])->save();
        });
    }

    /**
     * Book rows as back: receipt with signatures, movement log, consumables, status.
     *
     * @param  Collection<int, LoanItem>  $rows
     * @param  array<string, string|null>  $signatures
     *
     * @throws ValidationException
     */
    private function book(User $actor, Loan $loan, Collection $rows, array $signatures, bool $onPaper, string $returner, ?string $device): void
    {
        if (! $loan->isInternal() && ! $onPaper) {
            foreach ([SignatureRole::Returner, SignatureRole::Receiver] as $role) {
                if (! SignatureInput::isPng($signatures[$role->value] ?? null)) {
                    throw ValidationException::withMessages(["signatures.{$role->value}" => 'Die Unterschrift fehlt.']);
                }
            }
        }

        DB::transaction(function () use ($actor, $loan, $rows, $signatures, $onPaper, $returner, $device) {
            // locked, and only rows that are still out: a second tap or a repeated request finds
            // them booked and stops
            $loan->lockForTask();
            $this->ensureMode($loan, false);
            $rows = $this->rows($loan, false)->whereIn('id', $rows->modelKeys())->values();
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['loan' => 'Das ist schon als zurück gebucht.']);
            }

            // components not ticked are missing; what was there at the issue makes a defect
            foreach ($rows->filter(fn (LoanItem $row) => $row->isReturnHandled()) as $row) {
                $this->components->settleReturn($actor, $loan, $row);
            }
            $snapshot = $this->documents->returnSnapshot($loan, $rows, $returner, $actor);
            $document = $loan->documents()->create(['type' => DocumentType::ReturnReceipt, 'snapshot' => $snapshot, 'hash' => Snapshot::hash($snapshot), 'created_by' => $actor->id]);
            if (! $loan->isInternal()) {
                SignatureInput::store($loan, $document, [
                    SignatureRole::Returner->value => ['name' => $returner, 'image' => $signatures[SignatureRole::Returner->value] ?? null, 'user' => null],
                    SignatureRole::Receiver->value => ['name' => $actor->name, 'image' => $signatures[SignatureRole::Receiver->value] ?? null, 'user' => $actor],
                ], $onPaper, $device);
            }

            foreach ($rows as $row) {
                $checked = $row->isReturnHandled();
                // first the row, so the item is no longer locked by the loan
                $row->forceFill([
                    'returned_at' => now(),
                    'return_document_id' => $document->id,
                    'inspected_at' => $checked ? now() : null,
                    'inspected_by' => $checked ? $actor->id : null,
                ])->save();

                // single items and boxes; the pieces of a bulk item get their row when they lie at a
                // place again (StockBook::putBack at the stowing or in their box)
                if ($row->parent_id === null && ! $row->isBulk() && $row->return_state !== ReturnState::Missing) {
                    ItemMovement::record($row->item, MovementType::Return, null, null, $actor, $row->returned_quantity ?? $row->quantity, "Zurückgenommen von {$loan->number}.");
                }
                if ($checked) {
                    $this->bookItem($actor, $loan, $row, true);
                }
            }

            $this->finishIfBack($loan);
            $this->notifier->toContact($loan, new LoanReturned($loan, $document->id));
            $this->reportDefects($loan, $rows->filter(fn (LoanItem $row) => $row->isReturnHandled()));
        });
    }

    /**
     * Tell the borrower about defects found in the given rows: a note in the chat and a message.
     *
     * @param  Collection<int, LoanItem>  $rows
     */
    private function reportDefects(Loan $loan, Collection $rows): void
    {
        $defects = $rows->filter(fn (LoanItem $row) => $row->return_state !== null && $row->return_state !== ReturnState::Ok);
        if ($defects->isEmpty() || $loan->isInternal()) {
            return;
        }

        $loan->messages()->create([
            'sender' => LoanMessage::SYSTEM,
            'author_name' => 'Stocks',
            'body' => 'Mangel gemeldet: '.$defects->map(fn (LoanItem $row) => "{$row->item->name} ({$row->return_state->label()})")->implode(', ').'.',
        ]);
        $this->notifier->toContact($loan, new DefectReported($loan));
    }

    /**
     * Close the loan once every row is back. A rest of a partial issue that may still leave keeps
     * it open; IssueLoan calls this when such a rest is dropped.
     */
    public function finishIfBack(Loan $loan): void
    {
        if ($loan->status === LoanStatus::Issued && ! $loan->loanItems()->whereNull('returned_at')->exists()) {
            $loan->forceFill(['returned_at' => now()])->save();
            $this->finish($loan);
        }
    }

    /**
     * What a checked row means for its item: used up consumables are taken off the stock, missing
     * pieces of a bulk item stay on the row (missing_quantity), and a missing single item loses its
     * place (a missing row of a box leaves the box). Both are "vermisst" until they turn up
     * (ResolveMissing::found) or are written off with the defects.
     *
     * Pieces of a bulk item in a box go back into the box at once; pieces of a position of their
     * own wait to be put away (StowItem).
     */
    private function bookItem(User $actor, Loan $loan, LoanItem $row, bool $atReturn): void
    {
        $item = $row->item->refresh();

        if ($row->isBulk()) {
            $returned = $row->return_state === ReturnState::Missing ? (int) $row->returned_quantity : ($row->returned_quantity ?? $row->quantity);
            $short = $row->quantity - $returned;
            // consumables: what was counted as used up leaves the stock, the rest is missing; rows
            // returned before the count of its own count all of it as used up
            $consumed = ItemUnit::isConsumable($item->unit) ? min($row->consumed_quantity ?? $short, $short) : 0;
            if ($consumed > 0) {
                $this->stock->remove($actor, $item, false, min($consumed, $item->quantity), RetireReason::Consumed, "Verbraucht mit {$loan->number}.");
            }
            if ($short - $consumed > 0) {
                $row->forceFill(['missing_quantity' => $short - $consumed])->save();
            }
            if ($row->parent_id !== null && $row->stowed_at === null) {
                $this->backIntoBox($actor, $loan, $row, $returned);
            } elseif ($row->parent_id === null && $returned === 0 && $row->stowed_at === null) {
                // nothing came back (all used up or missing): nothing waits to be put away
                $row->forceFill(['stowed_at' => now()])->save();
            }

            return;
        }

        if ($row->return_state === ReturnState::Missing) {
            if ($item->place() !== null) {
                $this->moveItem->takeAway($actor, $item, MovementType::Move, note: "Fehlt nach der Rückgabe von {$loan->number}.");
            }
            $row->forceFill(['missing_item_id' => $item->id])->save();
        }
    }

    /**
     * Status of a loan whose rows are all back.
     */
    private function finish(Loan $loan): void
    {
        $rows = $loan->loanItems()->get();
        $status = match (true) {
            $rows->contains(fn (LoanItem $row) => $row->inspected_at === null) => LoanStatus::ReturnedUnchecked,
            $rows->contains(fn (LoanItem $row) => $row->return_state !== null && $row->return_state !== ReturnState::Ok) => LoanStatus::ClosedWithDefects,
            default => LoanStatus::Closed,
        };

        $loan->forceFill([
            'status' => $status,
            'inspected_at' => $status === LoanStatus::ReturnedUnchecked ? null : now(),
        ])->save();
        // a later return time does not matter any more
        LoanExtensionRequest::closeOpen($loan, 'Die Rückgabe ist gebucht.');
    }

    /**
     * Row with the number of a code.
     *
     * @param  Collection<int, LoanItem>  $rows
     */
    private function rowOf(Collection $rows, string $code): ?LoanItem
    {
        $item = $this->codes->find($code);

        if (! $item instanceof Item) {
            return null;
        }

        return $rows->first(fn (LoanItem $row) => $row->item->is($item));
    }

    /**
     * @throws ValidationException
     */
    private function ensureMode(Loan $loan, bool $inspect): void
    {
        if ($loan->status !== ($inspect ? LoanStatus::ReturnedUnchecked : LoanStatus::Issued)) {
            throw ValidationException::withMessages(['loan' => $inspect ? 'Bei dieser Buchung ist keine Prüfung offen.' : 'Zurücknehmen lässt sich nur eine ausgegebene Buchung.']);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureInScope(Loan $loan, bool $inspect, LoanItem $row): void
    {
        if (! $this->rows($loan, $inspect)->contains('id', $row->id)) {
            throw ValidationException::withMessages(['loan' => 'Die Position ist hier nicht offen.']);
        }
    }

    /**
     * Pieces of a bulk item in a box that came back: into the box again. With a box that is
     * missing itself they are missing with it.
     */
    private function backIntoBox(User $actor, Loan $loan, LoanItem $row, int $returned): void
    {
        $parent = $row->parent;
        if ($parent->return_state === ReturnState::Missing) {
            $row->forceFill(['missing_quantity' => (int) $row->missing_quantity + $returned, 'stowed_at' => now()])->save();

            return;
        }
        if ($returned > 0) {
            $this->stock->putBack($actor, $row->item, $parent->item, $returned, "Mit {$parent->item->number} zurück von {$loan->number}.");
        }
        $row->forceFill(['stowed_at' => now()])->save();
    }
}

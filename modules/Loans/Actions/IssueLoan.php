<?php

namespace Modules\Loans\Actions;

use App\Actions\Inventory\MoveItem;
use App\Actions\Inventory\StockBook;
use App\Enums\ItemKind;
use App\Enums\MovementType;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemPhoto;
use App\Models\ItemStock;
use App\Models\Location;
use App\Models\User;
use App\Support\Inventory\BoxContents;
use App\Support\Inventory\CodeLookup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Enums\DocumentType;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Enums\ReturnState;
use Modules\Loans\Enums\SignatureRole;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanComponentCheck;
use Modules\Loans\Models\LoanDocument;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Notifications\LoanIssued;
use Modules\Loans\Support\Availability;
use Modules\Loans\Support\LoanDocuments;
use Modules\Loans\Support\LoanItemInfo;
use Modules\Loans\Support\LoanNotifier;
use Modules\Loans\Support\SignatureInput;
use Modules\Loans\Support\Snapshot;

/**
 * The issue of a confirmed loan ("Warenausgang"), step by step. The state is kept on the server, so
 * it can be interrupted and continued on another device:
 *
 * 1. prepare(): the contents of every box become rows below it (refreshed until the end),
 * 2. check() / uncheck(): every scan ticks a row off, by hand as well; fewer pieces of a bulk
 *    item than booked split the position, the rest stays a position of its own; a row of the
 *    contents of a ticked box that is taken back stays here, and so do the pieces of a bulk row of
 *    the contents beyond the quantity chosen for it (leaveBehind()),
 * 3. defect(): a defect found now is documented (and may keep the row back); components(): the
 *    components of a row are ticked (CheckComponents),
 * 4. complete(): signatures (or "auf Papier"), the contract and the material list are frozen with
 *    their SHA-256 hash, the ticked items leave their place ("ausgegeben") and the time runs. A
 *    bulk item is not split: it keeps its place and stock, the row holds how many left. Components
 *    not ticked leave as missing.
 *
 * What is not ticked off is the rest (partial issue, no defect): it stays booked and leaves later
 * with the same steps and a material list of its own ("Nachtrag"; the contract is signed only the
 * first time), or it is dropped from the loan (drop()).
 */
class IssueLoan
{
    public function __construct(
        private readonly CodeLookup $codes,
        private readonly MoveItem $moveItem,
        private readonly Availability $availability,
        private readonly LoanDocuments $documents,
        private readonly ConfirmLoan $confirmLoan,
        private readonly RecordDefect $recordDefect,
        private readonly ReturnLoan $returnLoan,
        private readonly LoanNotifier $notifier,
        private readonly StockBook $stock,
        private readonly CheckComponents $components,
    ) {}

    /**
     * Bring the rows of the box contents in line with the boxes: new contents get a row, removed
     * ones lose theirs. Ticks of rows that stay are kept.
     *
     * @throws ValidationException
     */
    public function prepare(Loan $loan): void
    {
        $this->ensureIssuable($loan, leaving: false);

        DB::transaction(function () use ($loan) {
            // the contents of a box that left are frozen
            foreach ($loan->positions()->whereNull('issued_at')->with('item')->get() as $position) {
                $this->syncContents($loan, $position, $position->item, 0);
            }
        });
    }

    /**
     * Tick a row off by a scanned code (or by hand with the id of the row). A code that is not in
     * the loan returns the item, so the page can offer to add it.
     *
     * @return array{row: LoanItem|null, foreign: Item|null}
     *
     * @throws ValidationException
     */
    public function check(User $actor, Loan $loan, ?string $code, ?int $rowId, ?int $quantity = null, ?string $from = null): array
    {
        $this->ensureIssuable($loan);

        $row = $rowId ? $loan->loanItems()->whereNull('issued_at')->findOrFail($rowId) : $this->rowOf($loan, (string) $code);
        if ($row === null) {
            $item = $this->codes->find((string) $code);
            if (! $item instanceof Item) {
                throw ValidationException::withMessages(['code' => $this->codes->notFoundMessage((string) $code)]);
            }

            return ['row' => null, 'foreign' => $item];
        }

        // a box that came back unchecked counts only when its contents are ticked one by one
        if ($row->isUncheckedBox() && $row->children()->exists()) {
            throw ValidationException::withMessages(['code' => "{$row->item->number} kam ungeprüft zurück. Hake den Inhalt einzeln ab, dann ist die Box mit abgehakt."]);
        }

        // a bulk position: the place its pieces leave from (chosen, or the only one); it must hold
        // them, checked before anything changes
        if ($row->isBulk() && $row->parent_id === null) {
            $source = $this->sourceOf($row->item, $from ?? $row->source_key, 'from');
            if ($source instanceof Item && in_array($source->id, $this->boxesLeaving($loan), true)) {
                throw ValidationException::withMessages(['from' => "Die Stücke in {$source->number} gehen schon mit der Box mit. Wähle eine andere Stelle."]);
            }
            $there = ItemStock::for($row->item, $source)->quantity + $this->waitingPieces($row->item);
            if (($quantity ?? $row->quantity) > $there) {
                throw ValidationException::withMessages(['from' => StockBook::notThereMessage($row->item, $source, $there)]);
            }
        }

        if ($quantity !== null && $row->isBulk() && $row->parent_id === null) {
            if ($quantity < 1 || $quantity > $row->item->quantity) {
                throw ValidationException::withMessages(['quantity' => "Die Menge muss zwischen 1 und {$row->item->quantity} liegen."]);
            }
            Availability::exclusively(fn () => DB::transaction(function () use ($loan, $row, $quantity) {
                $check = $this->availability->check($row->item, $quantity, $loan->pickup_at, $loan->return_at, $loan);
                if ($check['blocked']) {
                    throw ValidationException::withMessages(['quantity' => $this->availability->message($row->item, $check)]);
                }
                // a changed count: the rest split off before joins again first
                $this->joinRests($loan, $row);
                // fewer pieces than booked: the rest stays booked as a position of its own
                if ($quantity < $row->quantity) {
                    $loan->loanItems()->create(['item_id' => $row->item_id, 'quantity' => $row->quantity - $quantity]);
                }
                $row->quantity = $quantity;
                $row->save();
            }));
        }
        // a bulk row of the contents of a box: fewer pieces than in the box, the others stay here
        if ($quantity !== null && $row->isBulk() && $row->parent_id !== null) {
            if ($quantity < 1 || $quantity > $row->quantity) {
                throw ValidationException::withMessages(['quantity' => "Die Menge muss zwischen 1 und {$row->quantity} liegen, mehr ist nicht in der Box."]);
            }
            $row->forceFill(['issue_quantity' => $quantity < $row->quantity ? $quantity : null])->save();
        }
        if ($from !== null && $row->isBulk() && $row->parent_id === null) {
            $row->forceFill(['source_key' => $from])->save();
        }
        $this->tick($row, ['checked_at' => now(), 'checked_by' => $actor->id, 'checked_by_scan' => $rowId === null]);

        return ['row' => $row, 'foreign' => null];
    }

    /**
     * Tick the components ("Bestandteile") of a row: what is missing per component id, null takes
     * the tick back. Not for sets, they are counted at the return.
     *
     * @param  array<int|string, int|string|null>  $missing
     *
     * @throws ValidationException
     */
    public function components(User $actor, Loan $loan, LoanItem $row, array $missing): void
    {
        $this->ensureIssuable($loan, leaving: false);
        if ($row->issued_at !== null) {
            throw ValidationException::withMessages(['components' => 'Das ist schon ausgegeben.']);
        }
        $this->components->tick($actor, $row, LoanComponentCheck::ISSUE, $missing);
    }

    /**
     * Take the tick of a row back.
     */
    public function uncheck(Loan $loan, LoanItem $row): void
    {
        $this->ensureIssuable($loan, leaving: false);
        if ($row->issued_at !== null) {
            throw ValidationException::withMessages(['loan' => 'Das ist schon ausgegeben.']);
        }

        DB::transaction(function () use ($loan, $row) {
            $this->tick($row, ['checked_at' => null, 'checked_by' => null, 'checked_by_scan' => false]);
            // a row of the contents taken back stays here whole; ticked again, all its pieces go
            if ($row->parent_id !== null && $row->issue_quantity !== null) {
                $row->forceFill(['issue_quantity' => null])->save();
            }
            // a split bulk position becomes one again
            if ($row->parent_id === null && $row->isBulk()) {
                $this->joinRests($loan, $row);
            }
        });
    }

    /**
     * Join the rests split off a bulk position (not ticked, not left) into it again.
     */
    private function joinRests(Loan $loan, LoanItem $row): void
    {
        $rests = $loan->positions()->whereKeyNot($row->id)->where('item_id', $row->item_id)->whereNull('issued_at')->whereNull('checked_at')->get();
        if ($rests->isNotEmpty()) {
            $row->forceFill(['quantity' => $row->quantity + $rests->sum('quantity')])->save();
            LoanItem::whereIn('id', $rests->modelKeys())->delete();
        }
    }

    /**
     * Document a defect found at the issue (damaged, dirty, incomplete) with note and photos.
     * "Beschädigt" changes the condition. Kept back, the row is no longer ticked and becomes rest.
     *
     * @param  list<UploadedFile>  $photos
     *
     * @throws ValidationException
     */
    public function defect(User $actor, Loan $loan, LoanItem $row, ReturnState $state, string $note, ?ItemCondition $condition, array $photos, bool $keepBack): void
    {
        $this->ensureIssuable($loan, leaving: false);
        if ($row->issued_at !== null || $state === ReturnState::Ok || $state === ReturnState::Missing) {
            throw ValidationException::withMessages(['state' => 'Bei der Ausgabe gibt es beschädigt, verschmutzt oder unvollständig.']);
        }

        DB::transaction(function () use ($actor, $loan, $row, $state, $note, $condition, $photos, $keepBack) {
            $this->recordDefect->handle($actor, $loan, $row->item, $state, $note, $condition, $photos, 'bei der Ausgabe von');
            $row->forceFill(['issue_state' => $state, 'issue_note' => $note])->save();
            // only a position stays back; the contents of a box go with their box
            if ($keepBack && $row->parent_id === null && $row->checked_at !== null) {
                $this->uncheck($loan, $row);
            }
        });
    }

    /**
     * Take the defect mark of a row back. A changed condition stays changed.
     */
    public function resetDefect(Loan $loan, LoanItem $row): void
    {
        $this->ensureIssuable($loan, leaving: false);
        if ($row->issued_at === null) {
            $row->forceFill(['issue_state' => null, 'issue_note' => null])->save();
        }
    }

    /**
     * Drop a rest from the loan: a position that did not leave and will not leave later. A loan
     * that is out and has everything else back is closed.
     *
     * @throws ValidationException
     */
    public function drop(Loan $loan, LoanItem $position): void
    {
        $this->ensureIssuable($loan, leaving: false);
        if ($position->parent_id !== null || $position->issued_at !== null) {
            throw ValidationException::withMessages(['loan' => 'Streichen lässt sich nur eine Position, die noch nicht ausgegeben ist.']);
        }

        DB::transaction(function () use ($loan, $position) {
            $loan->lockForTask();
            // a confirmed loan without positions would hold nothing: that is a cancellation
            if ($loan->status === LoanStatus::Confirmed && ! $loan->positions()->whereKeyNot($position->id)->exists()) {
                throw ValidationException::withMessages(['loan' => 'Das ist die letzte Position. Storniere die Buchung, wenn nichts mitgehen soll.']);
            }
            $before = ChangePositions::describe($loan, $position);
            $position->delete();
            ChangePositions::log($loan, $before, null, 'bei der Ausgabe gestrichen');
            $this->returnLoan->finishIfBack($loan->refresh());
        });
    }

    /**
     * Tick a row (or take the tick back) together with the rows it belongs to: a box takes its
     * contents along, and a box whose contents are all ticked is ticked itself. A box that came back
     * unchecked before does not tick its contents, they are ticked one by one. Taking back a row of
     * the contents leaves the box ticked: that row stays here.
     *
     * @param  array{checked_at: mixed, checked_by: int|null, checked_by_scan: bool}  $fields
     */
    private function tick(LoanItem $row, array $fields): void
    {
        $row->forceFill($fields)->save();
        $ticking = $fields['checked_at'] !== null;

        if (! $ticking || ! $row->isUncheckedBox()) {
            LoanItem::whereIn('id', $row->descendantIds())->update($fields);
        }

        // a box whose contents are all ticked is ticked itself; taking a row of the contents back
        // keeps the box ticked: the box leaves, the row stays here (leaveBehind())
        for ($parent = $row->parent; $ticking && $parent !== null; $parent = $parent->parent) {
            if ($parent->children()->whereNull('checked_at')->exists()) {
                break;
            }
            $parent->forceFill($fields)->save();
        }
    }

    /**
     * Someone else picks up: the responsible person changes before the signature. The new
     * contact must be complete.
     *
     * @throws ValidationException
     */
    public function changeResponsible(Loan $loan, Contact $contact): void
    {
        // the contract names the person; a supplement is signed by the same one
        $this->ensureConfirmed($loan);
        if ($missing = $contact->missingFields()) {
            throw ValidationException::withMessages(['responsible_contact_id' => "Bei {$contact->name} fehlen noch: ".implode(', ', $missing).'.']);
        }

        $loan->update(['responsible_contact_id' => $contact->id]);
    }

    /**
     * Finish the issue.
     *
     * @param  array<string, string|null>  $signatures  png data uris by role (responsible, issuer)
     * @param  bool  $onPaper  both signed a printout instead
     * @param  UploadedFile|null  $scan  photo or scan of the signed paper
     *
     * @throws ValidationException
     */
    public function complete(User $issuer, Loan $loan, array $signatures, bool $onPaper, ?UploadedFile $scan, ?string $device): void
    {
        $this->prepare($loan);
        if (! $loan->isInternal() && ! $onPaper) {
            foreach ([SignatureRole::Responsible, SignatureRole::Issuer] as $role) {
                if (! SignatureInput::isPng($signatures[$role->value] ?? null)) {
                    throw ValidationException::withMessages(["signatures.{$role->value}" => 'Die Unterschrift fehlt.']);
                }
            }
        }

        // one at a time (an early pickup reserves a new time), and the loan locked, so a second
        // tap or a repeated request finds it issued and does nothing
        Availability::exclusively(fn () => DB::transaction(function () use ($issuer, $loan, $signatures, $onPaper, $scan, $device) {
            $loan->lockForTask();
            $this->ensureIssuable($loan);
            $first = $loan->status === LoanStatus::Confirmed;

            $leaving = $loan->positions()->whereNull('issued_at')->whereNotNull('checked_at')->with('item')->get();
            if ($leaving->isEmpty()) {
                throw ValidationException::withMessages(['loan' => 'Noch nichts abgehakt.']);
            }
            // contents of a leaving box that are not ticked stay here, at the place of the box
            $this->leaveBehind($issuer, $loan, $leaving);
            if ($first && ($problems = $this->confirmLoan->responsibleProblems($loan))) {
                throw ValidationException::withMessages(['loan' => implode(' ', $problems)]);
            }

            // picked up early: the time starts now, if nothing of what leaves collides (the rest
            // keeps its time)
            if ($first && $loan->pickup_at->isFuture()) {
                if ($problems = $this->availability->problems($loan, now(), $loan->return_at, $leaving)) {
                    throw ValidationException::withMessages(['loan' => 'Eine Ausgabe vor dem Abholtermin geht nicht: '.implode(' ', $problems)]);
                }
                $loan->pickup_at = now();
            }

            $rowIds = $leaving->flatMap(fn (LoanItem $position) => [$position->id, ...$position->descendantIds()])->all();
            foreach (LoanItem::whereIn('id', $rowIds)->with('item.condition')->get() as $row) {
                $row->condition_at_issue = $row->item->condition->name;
                $row->save();
                // components not ticked leave as missing
                $this->components->settleIssue($row);
            }

            $snapshot = $this->documents->issueSnapshot($loan, $issuer, $leaving, ! $first);
            $hash = Snapshot::hash($snapshot);
            // the contract only the first time; a supplement gets a material list of its own
            $types = $loan->isInternal() || ! $first ? [DocumentType::MaterialList] : [DocumentType::Contract, DocumentType::MaterialList];
            $list = null;
            $created = [];
            foreach ($types as $type) {
                $document = $loan->documents()->create(['type' => $type, 'snapshot' => $snapshot, 'hash' => $hash, 'created_by' => $issuer->id]);
                $created[] = $document->id;
                $list = $type === DocumentType::MaterialList ? $document : $list;
                if (! $loan->isInternal()) {
                    SignatureInput::store($loan, $document, [
                        SignatureRole::Responsible->value => ['name' => $loan->responsible->name, 'image' => $signatures[SignatureRole::Responsible->value] ?? null, 'user' => null],
                        SignatureRole::Issuer->value => ['name' => $issuer->name, 'image' => $signatures[SignatureRole::Issuer->value] ?? null, 'user' => $issuer],
                    ], $onPaper, $device);
                }
            }
            if ($scan) {
                $this->storeScan($issuer, $loan, $scan);
            }

            // the items leave their place; the contents of a box stay in it and travel along. Pieces
            // of a bulk item leave the place they are taken from (the chosen source of a position,
            // the box of a row of its contents)
            $note = "Ausgegeben mit {$loan->number}.";
            foreach ($leaving as $position) {
                if ($position->item->kind !== ItemKind::Bulk) {
                    $this->moveItem->takeAway($issuer, $position->item, MovementType::Issue, note: $note);

                    continue;
                }
                $source = $this->sourceOf($position->item, $position->source_key, 'loan');
                $this->stowWaiting($issuer, $loan, $position->item, $source, $position->quantity);
                $this->stock->takeOut($issuer, $position->item, $source, $position->quantity, $note);
            }
            $inBoxes = LoanItem::whereIn('id', $rowIds)->whereNotNull('parent_id')->with(['item', 'parent.item'])->get()
                ->filter(fn (LoanItem $row) => $row->isBulk());
            foreach ($inBoxes as $row) {
                $this->stock->takeOut($issuer, $row->item, $row->parent->item, $row->quantity, $note);
            }
            LoanItem::whereIn('id', $rowIds)->update(['issued_at' => now(), 'issue_document_id' => $list->id]);

            if ($first) {
                $loan->forceFill([
                    'status' => LoanStatus::Issued,
                    'issued_at' => now(),
                    'issuer_id' => $issuer->id,
                    'contract_text' => $snapshot['contract'],
                ]);
            }
            $loan->save();

            // contract and material list of this issue to the borrower
            $this->notifier->toContact($loan, new LoanIssued($loan, $created));
        }));
    }

    /**
     * Place a bulk position takes its pieces from (StockBook::sourceOf). Without a choice and with
     * no pieces at any place, the place pieces that came back but wait to be put away go to.
     *
     * @throws ValidationException
     */
    /**
     * Boxes that leave whole with the loan, with the boxes in them: the pieces of a bulk position
     * never leave from them, the pieces in them go with the box.
     *
     * @return list<int>
     */
    public function boxesLeaving(Loan $loan): array
    {
        $ids = [];
        $boxes = Item::whereIn('id', $loan->loanItems()->whereNull('parent_id')->pluck('item_id'))->where('is_container', true)->get();
        foreach ($boxes as $box) {
            $ids = [...$ids, $box->id, ...Item::whereIn('id', $this->availability->contentsOf($box))->where('is_container', true)->pluck('id')->all()];
        }

        return array_values(array_unique($ids));
    }

    private function sourceOf(Item $item, ?string $key, string $field): Location|Item|null
    {
        try {
            return StockBook::sourceOf($item, $key, $field);
        } catch (ValidationException $exception) {
            $waiting = $key === null || $key === '' ? $this->waitingRows($item)->first() : null;
            if ($waiting === null) {
                throw $exception;
            }

            return LoanItemInfo::stowPlaceOf($waiting);
        }
    }

    /**
     * Positions of other loans whose pieces came back and wait to be put away ("Einräumen").
     *
     * @return Collection<int, LoanItem>
     */
    private function waitingRows(Item $item): Collection
    {
        return StowItem::pending()->where('item_id', $item->id)->whereNull('parent_id')->oldest('id')->get();
    }

    /**
     * Pieces that came back and wait to be put away: they can leave again at once.
     */
    private function waitingPieces(Item $item): int
    {
        return (int) $this->waitingRows($item)->sum(fn (LoanItem $row) => $row->returned_quantity ?? $row->quantity);
    }

    /**
     * Pieces that wait to be put away and leave again at once are first put at the source (as if
     * stowed there), as far as the source has too few.
     */
    private function stowWaiting(User $issuer, Loan $loan, Item $item, Location|Item|null $source, int $needed): void
    {
        $there = ItemStock::for($item, $source)->quantity;
        foreach ($this->waitingRows($item) as $row) {
            if ($there >= $needed) {
                return;
            }
            $returned = (int) ($row->returned_quantity ?? $row->quantity);
            if ($returned > 0) {
                $this->stock->putBack($issuer, $item, $source, $returned, "Gleich wieder ausgegeben mit {$loan->number}.");
            }
            $row->forceFill(['stowed_at' => now()])->save();
            $there += $returned;
        }
    }

    /**
     * Rows of the contents of leaving boxes that do not leave: rows without tick, and the pieces of
     * a bulk row beyond the quantity chosen at the issue (issue_quantity). They are taken out of
     * their box and put where the outermost leaving box stands (without place if it has none; bulk
     * pieces then go to "Eingang"); a row that stays leaves the loan with the rows of its own
     * contents, so neither the material list nor the return expects them. Rows inside a row that
     * stays go along with it and are not moved on their own.
     *
     * @param  Collection<int, LoanItem>  $leaving
     *
     * @throws ValidationException
     */
    private function leaveBehind(User $actor, Loan $loan, Collection $leaving): void
    {
        foreach ($leaving as $position) {
            $rows = LoanItem::whereIn('id', $position->descendantIds())->with(['item', 'parent.item'])->get()->keyBy('id');
            // a row leaves when it is ticked and every box above it leaves
            $leaves = [$position->id => true];
            $isLeaving = function (LoanItem $row) use (&$isLeaving, &$leaves, $rows): bool {
                return $leaves[$row->id] ??= $row->checked_at !== null && ($leaves[$row->parent_id] ?? $isLeaving($rows[$row->parent_id]));
            };
            $target = $position->item->place();

            foreach ($rows as $row) {
                if (! ($leaves[$row->parent_id] ?? $isLeaving($rows[$row->parent_id]))) {
                    continue;
                }
                $box = $row->parent->item;
                if (! $isLeaving($row)) {
                    $note = "Bleibt bei der Ausgabe von {$loan->number} hier, aus {$box->number} genommen.";
                    // pieces of a bulk item go where the box stands, without place into "Eingang"
                    match (true) {
                        $row->isBulk() => $this->stock->transfer($actor, $row->item, $box, $target, $row->quantity, $note),
                        $target !== null => $this->moveItem->handle($actor, $row->item, $target, note: $note),
                        default => $this->moveItem->takeAway($actor, $row->item, MovementType::Move, note: $note),
                    };
                    LoanItem::whereIn('id', [$row->id, ...$row->descendantIds()])->delete();

                    continue;
                }
                // fewer pieces than in the box: the others stay here
                if ($row->isBulk() && $row->issue_quantity !== null && $row->issue_quantity < $row->quantity) {
                    $staying = $row->quantity - $row->issue_quantity;
                    $this->stock->transfer($actor, $row->item, $box, $target, $staying, "{$staying} {$row->item->unit} bleiben bei der Ausgabe von {$loan->number} hier, aus {$box->number} genommen.");
                    $row->forceFill(['quantity' => $row->issue_quantity, 'issue_quantity' => null])->save();
                }
            }
        }
    }

    /**
     * Store the photo or scan of a paper signed on paper (S3).
     */
    public function storeScan(User $actor, Loan $loan, UploadedFile $scan): LoanDocument
    {
        $path = $scan->store("loans/{$loan->id}", ItemPhoto::DISK);
        if ($path === false) {
            throw ValidationException::withMessages(['scan' => 'Das Blatt konnte nicht gespeichert werden, der Speicher ist gerade nicht erreichbar.']);
        }

        return $loan->documents()->create(['type' => DocumentType::PaperScan, 'path' => $path, 'created_by' => $actor->id]);
    }

    /**
     * Row of the loan with the number of a code: a position or a row of a box.
     */
    private function rowOf(Loan $loan, string $code): ?LoanItem
    {
        $item = $this->codes->find($code);

        // a split bulk item: the part that is not ticked yet first, then positions before the contents
        // of boxes (the issue page picks the same row for the quantity it sends)
        return $item instanceof Item
            ? $loan->loanItems()->where('item_id', $item->id)->whereNull('issued_at')
                ->orderByRaw('checked_at is not null')->orderByRaw('parent_id is not null')->orderBy('id')->first()
            : null;
    }

    /**
     * Rows of the contents of a box, boxes in it included.
     */
    private function syncContents(Loan $loan, LoanItem $parent, Item $box, int $depth): void
    {
        if (! $box->is_container || $depth > 20) {
            return;
        }

        // items of the box and the pieces of bulk items in it (with the quantity in this box)
        $contents = BoxContents::of($box)->filter(fn (array $entry) => $entry['quantity'] > 0);
        $parent->children()->whereNotIn('item_id', $contents->map(fn (array $entry) => $entry['item']->id)->all())->delete();
        foreach ($contents as $entry) {
            $item = $entry['item'];
            $row = $parent->children()->firstOrCreate(['item_id' => $item->id], ['loan_id' => $loan->id, 'quantity' => $entry['quantity']]);
            // a chosen quantity of pieces that the box no longer exceeds means all of them
            $chosen = $row->issue_quantity !== null && $row->issue_quantity < $entry['quantity'] ? $row->issue_quantity : null;
            $row->forceFill(['quantity' => $entry['quantity'], 'issue_quantity' => $chosen, 'source_key' => $entry['stock']?->place_key])->save();
            if ($entry['stock'] === null) {
                $this->syncContents($loan, $row, $item, $depth + 1);
            }
        }
    }

    /**
     * Check if something of the loan is left to issue: a confirmed loan, or an issued one with a
     * rest of a partial issue.
     */
    public static function hasRest(Loan $loan): bool
    {
        return $loan->status === LoanStatus::Issued && $loan->positions()->whereNull('issued_at')->exists();
    }

    /**
     * @throws ValidationException
     */
    private function ensureConfirmed(Loan $loan): void
    {
        if ($loan->status !== LoanStatus::Confirmed) {
            throw ValidationException::withMessages(['loan' => 'Das geht nur vor der ersten Ausgabe.']);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureIssuable(Loan $loan, bool $leaving = true): void
    {
        if ($loan->status !== LoanStatus::Confirmed && ! self::hasRest($loan)) {
            throw ValidationException::withMessages(['loan' => 'Ausgeben lässt sich nur eine bestätigte Buchung oder der Rest einer Teilausgabe.']);
        }
        // after the return time nothing is held any more: first a new time, or drop the rest
        if ($leaving && $loan->return_at->isPast()) {
            throw ValidationException::withMessages(['loan' => $loan->status === LoanStatus::Confirmed
                ? 'Der Rückgabetermin ist vorbei, die Buchung wurde nicht abgeholt. Ändere erst den Zeitraum oder storniere sie.'
                : 'Der Rückgabetermin ist vorbei, der Rest wurde nicht abgeholt. Verlängere die Buchung oder streiche den Rest.']);
        }
    }

    /**
     * Check if the rest of a partial issue missed its time: it holds nothing any more and waits to
     * be dropped (or the loan to be extended).
     */
    public static function restExpired(Loan $loan): bool
    {
        return self::hasRest($loan) && $loan->return_at->isPast();
    }
}

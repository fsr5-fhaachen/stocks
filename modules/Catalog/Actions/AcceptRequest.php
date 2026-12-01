<?php

namespace Modules\Catalog\Actions;

use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Support\CatalogEntries;
use Modules\Catalog\Support\RequestBadge;
use Modules\Loans\Actions\ChangePositions;
use Modules\Loans\Actions\SaveLoan;
use Modules\Loans\Enums\LoanKind;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Loan;
use Modules\Loans\Support\Availability;

/**
 * Accept a request: find the contact by its e-mail or create it, then make a draft loan with the
 * time, purpose, the free text as note and the positions (free pieces of a kind first). The
 * members edit and confirm the loan as usual; the borrower page and its mail come with the
 * confirmation. Positions that can not be added are reported, not lost.
 */
class AcceptRequest
{
    public function __construct(
        private readonly SaveLoan $saveLoan,
        private readonly ChangePositions $positions,
        private readonly CatalogEntries $entries,
        private readonly Availability $availability,
    ) {}

    /**
     * @return array{0: Loan, 1: list<string>} the draft and the positions that could not be added
     *
     * @throws ValidationException
     */
    public function handle(User $actor, CatalogRequest $request): array
    {
        return DB::transaction(function () use ($actor, $request) {
            // locked, so two members accepting at once make one loan
            if (CatalogRequest::whereKey($request->id)->lockForUpdate()->first()?->status !== RequestStatus::Open) {
                throw ValidationException::withMessages(['request' => 'Die Anfrage ist nicht mehr offen.']);
            }
            $contact = $this->contactFor($request);
            $loan = $this->saveLoan->handle($actor, null, [
                'kind' => LoanKind::External->value,
                'responsible_contact_id' => $contact->id,
                'pickup_at' => $request->pickup_at->toIso8601String(),
                'return_at' => $request->return_at->toIso8601String(),
                'purpose' => mb_substr($request->purpose, 0, 200),
                'notes' => trim("Aus Anfrage {$request->number}.\n\n".($request->free_text ?? '')),
            ]);

            $skipped = [];
            foreach ($request->items()->with('item')->get() as $position) {
                $items = $this->itemsFor($request, $position->item, $position->quantity);
                if ($position->item !== null && array_sum(array_column($items, 1)) < $position->quantity) {
                    $skipped[] = "{$position->name}: nur ".array_sum(array_column($items, 1))." von {$position->quantity} im Verleih.";
                }
                foreach ($items as [$item, $quantity]) {
                    try {
                        $this->positions->add($loan, $item, $quantity);
                    } catch (ValidationException $exception) {
                        $skipped[] = "{$position->name}: ".collect($exception->errors())->flatten()->first();
                    }
                }
                if ($position->item === null) {
                    $skipped[] = "{$position->name}: gibt es nicht mehr.";
                }
            }

            $request->forceFill([
                'status' => RequestStatus::Accepted,
                'decided_at' => now(),
                'decided_by' => $actor->id,
                'contact_id' => $contact->id,
                'loan_id' => $loan->id,
            ])->save();
            DB::afterCommit(fn () => RequestBadge::forget());

            return [$loan, $skipped];
        });
    }

    /**
     * Contact with the e-mail of the request, or a new one with its data.
     */
    public function contactFor(CatalogRequest $request): Contact
    {
        return $this->existingContact($request) ?? Contact::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'faculty_id' => $request->faculty_id,
            'council_id' => $request->council_id,
        ]);
    }

    /**
     * Contact that already has the e-mail of the request, null if there is none.
     */
    public function existingContact(CatalogRequest $request): ?Contact
    {
        return Contact::whereRaw('lower(email) = ?', [mb_strtolower($request->email)])->orderBy('id')->first();
    }

    /**
     * Items and quantities of a position: a bulk item or a box itself, or as many pieces of a kind
     * as wanted, free ones first.
     *
     * @return list<array{0: Item, 1: int}>
     */
    private function itemsFor(CatalogRequest $request, ?Item $item, int $quantity): array
    {
        if ($item === null) {
            return [];
        }
        $entry = $this->entries->entryWith($request->portal, $item->id);
        if ($entry === null) {
            // no longer released or broken: the members decide in the draft
            return $item->isBulk() || $item->is_container ? [[$item, $quantity]] : [[$item, 1]];
        }
        if ($entry->kind() !== 'single') {
            return [[$entry->first(), $quantity]];
        }

        $pieces = $entry->pieces()->sortBy(fn (Item $piece) => $this->availability->check($piece, 1, $request->pickup_at, $request->return_at)['blocked'] ? 1 : 0);

        return $pieces->take($quantity)->map(fn (Item $piece) => [$piece, 1])->values()->all();
    }
}

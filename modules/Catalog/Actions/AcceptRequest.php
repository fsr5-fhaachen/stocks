<?php

namespace Modules\Catalog\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Support\RequestBadge;
use Modules\Catalog\Support\SelectionCheck;
use Modules\Loans\Actions\ChangePositions;
use Modules\Loans\Actions\SaveLoan;
use Modules\Loans\Enums\LoanKind;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Loan;

/**
 * Accept a request: find the contact by its e-mail or create it, then make a draft loan with the
 * time, purpose, the free text as note and the positions as SelectionCheck::allocate() plans them
 * (boxes first, nothing twice, free and loose pieces of a kind first). The
 * members edit and confirm the loan as usual; the borrower page and its mail come with the
 * confirmation. Positions that can not be added are reported, not lost.
 */
class AcceptRequest
{
    public function __construct(
        private readonly SaveLoan $saveLoan,
        private readonly ChangePositions $positions,
        private readonly SelectionCheck $selection,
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

            // the plan lists the boxes first, so a box never fails because something of it is
            // already a position
            $skipped = [];
            $names = $request->items()->pluck('name', 'id');
            foreach ($this->selection->allocate($request) as $positionId => $allocated) {
                array_push($skipped, ...$allocated['notes']);
                foreach ($allocated['items'] as $planned) {
                    [$item, $quantity] = $planned;
                    try {
                        // pieces of a bulk item: the place they leave from, where it matters
                        $this->positions->add($loan, $item, $quantity, $planned[2] ?? null);
                    } catch (ValidationException $exception) {
                        $skipped[] = ($names[$positionId] ?? $item->name).': '.collect($exception->errors())->flatten()->first();
                    }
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
}

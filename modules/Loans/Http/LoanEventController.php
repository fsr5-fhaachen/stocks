<?php

namespace Modules\Loans\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Events\Models\Event;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Loan;
use Modules\Loans\Support\LoanDocuments;

/**
 * Tab "Material" on the page of an event: its loans, their common material list and the borrower
 * suggested for new loans of the event.
 */
class LoanEventController extends Controller
{
    /**
     * The loans of an event and what they take along, cancelled ones left out of the material.
     */
    public function show(Request $request, Event $event, LoanDocuments $documents): JsonResponse
    {
        $loans = Loan::where('event_id', $event->id)->orderBy('pickup_at')->with('responsible', 'responsibleUser', 'borrower')->get();
        $borrower = Contact::find($event->responsible_contact_id);
        $canManage = $request->user()->can('loans.manage');

        return response()->json([
            'loans' => $loans->map(fn (Loan $loan) => $loan->summary()),
            'materials' => $loans->reject(fn (Loan $loan) => $loan->status === LoanStatus::Cancelled)
                ->flatMap(fn (Loan $loan) => array_map(fn (array $row) => [...$row, 'loan' => $loan->number], $documents->positions($loan)))->values(),
            // a deleted contact is only its name
            'borrower' => $borrower?->summary($canManage) ?? ($event->responsible_name ? ['id' => null, 'name' => $event->responsible_name] : null),
            'councils' => $canManage ? Council::options() : [],
        ]);
    }

    /**
     * Set the borrower suggested for new loans of the event, or remove it.
     */
    public function borrower(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate(['contact_id' => ['nullable', 'integer', 'exists:contacts,id']]);
        $event->forceFill(['responsible_contact_id' => $validated['contact_id'] ?? null, 'responsible_name' => null])->save();

        return response()->json(['borrower' => Contact::find($event->responsible_contact_id)?->summary(true)]);
    }
}

<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Actions\AcceptRequest;
use Modules\Catalog\Actions\DeclineRequest;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Models\CatalogRequestItem;
use Modules\Catalog\Support\CatalogEntries;
use Modules\Catalog\Support\RequestsTable;
use Modules\Catalog\Support\SelectionCheck;

/**
 * Requests of the public page for the members (Verleih › Anfragen): list, one request with the
 * current availability of its positions, accept (contact and draft loan) and decline.
 */
class RequestController extends Controller
{
    /**
     * The list, also as live update.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $table = new RequestsTable($request);
        if ($table->wantsChanges()) {
            return $table->changesResponse();
        }

        return Inertia::render('Catalog::Requests/Index', [
            'requests' => $table->scroll(),
            'statuses' => collect([RequestStatus::Open, RequestStatus::Accepted, RequestStatus::Declined])
                ->map(fn (RequestStatus $status) => ['value' => $status->value, 'label' => $status->label()])->all(),
            'filters' => $request->only(['status', 'unconfirmed']),
        ]);
    }

    /**
     * One request with its positions, whether they are free now, and the contact it would get.
     */
    public function show(CatalogRequest $catalogRequest, CatalogEntries $entries, AcceptRequest $accept, SelectionCheck $selection): Response
    {
        $catalogRequest->load(['items.item', 'faculty.council', 'council', 'loan', 'decider', 'contact']);
        $known = $catalogRequest->contact ?? $accept->existingContact($catalogRequest);
        // what accepting would book: boxes and what comes with them, short positions
        $plan = $catalogRequest->status === RequestStatus::Open ? $selection->allocate($catalogRequest) : [];

        return Inertia::render('Catalog::Requests/Show', [
            'request' => [
                ...$catalogRequest->only(['id', 'number', 'name', 'email', 'phone', 'purpose', 'free_text', 'decline_reason', 'is_external']),
                'portal' => $catalogRequest->portal->label(),
                'affiliation' => $catalogRequest->affiliation(),
                'status' => $catalogRequest->status->value,
                'status_label' => $catalogRequest->status->label(),
                'status_variant' => $catalogRequest->status->variant(),
                'pickup_at' => $catalogRequest->pickup_at->toIso8601String(),
                'return_at' => $catalogRequest->return_at->toIso8601String(),
                'created_at' => $catalogRequest->created_at->toIso8601String(),
                'confirmed_at' => $catalogRequest->confirmed_at?->toIso8601String(),
                'decided_at' => $catalogRequest->decided_at?->toIso8601String(),
                'decided_by' => $catalogRequest->decider?->name,
                'loan' => $catalogRequest->loan ? ['id' => $catalogRequest->loan->id, 'number' => $catalogRequest->loan->number] : null,
                'items' => $catalogRequest->items->map(fn (CatalogRequestItem $position) => [
                    'id' => $position->id,
                    'name' => $position->name,
                    'quantity' => $position->quantity,
                    'item' => $position->item ? ['id' => $position->item->id, 'number' => $position->item->number] : null,
                    ...$this->availabilityOf($catalogRequest, $position, $entries),
                    'notes' => array_map(fn (string $note) => preg_replace('/^'.preg_quote($position->name, '/').': /u', '', $note), [...$plan[$position->id]['info'] ?? [], ...$plan[$position->id]['notes'] ?? []]),
                ])->values(),
            ],
            // contact found by the e-mail, null: a new one is created when accepting
            'contact' => $known ? ['id' => $known->id, 'name' => $known->name] : null,
        ]);
    }

    /**
     * Accept: contact and draft loan, then the loan opens.
     */
    public function accept(Request $request, CatalogRequest $catalogRequest, AcceptRequest $accept): RedirectResponse
    {
        [$loan, $skipped] = $accept->handle($request->user(), $catalogRequest);

        $redirect = to_route('loans.show', $loan)->with('success', "Aus {$catalogRequest->number} wurde der Entwurf {$loan->number}. Prüfe ihn und bestätige ihn, dann bekommt die Person ihre Verleihseite.");

        return $skipped ? $redirect->with('warning', 'Nicht übernommen: '.implode(' ', $skipped)) : $redirect;
    }

    /**
     * Decline with an optional reason; the guest gets a mail.
     */
    public function decline(Request $request, CatalogRequest $catalogRequest, DeclineRequest $decline): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);
        $decline->handle($request->user(), $catalogRequest, $validated['reason'] ?? null);

        return back()->with('success', "{$catalogRequest->number} wurde abgelehnt.");
    }

    /**
     * How much of a position is free in the time of the request, null if the item is gone.
     *
     * @return array{free: int|null, total: int|null}
     */
    private function availabilityOf(CatalogRequest $request, CatalogRequestItem $position, CatalogEntries $entries): array
    {
        $entry = $position->item ? $entries->entryWith($request->portal, $position->item->id) : null;
        if ($entry === null) {
            return ['free' => null, 'total' => null];
        }

        return ['free' => $entries->freeOf($entry, $request->pickup_at, $request->return_at), 'total' => $entry->total()];
    }
}

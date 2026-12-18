<?php

namespace Modules\Loans\Http;

use App\Enums\RetireReason;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemStock;
use App\Models\ItemUnit;
use App\Models\User;
use App\Support\QrCode;
use App\Support\Settings;
use App\Support\Surface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Events\Models\Event;
use Modules\Loans\Actions\ArchiveLoan;
use Modules\Loans\Actions\CancelLoan;
use Modules\Loans\Actions\ChangePositions;
use Modules\Loans\Actions\ConfirmLoan;
use Modules\Loans\Actions\ExtendLoan;
use Modules\Loans\Actions\IssueLoan;
use Modules\Loans\Actions\ReturnLoan;
use Modules\Loans\Actions\SaveLoan;
use Modules\Loans\Actions\StowItem;
use Modules\Loans\Enums\DocumentType;
use Modules\Loans\Enums\LoanKind;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Enums\ReturnState;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanDocument;
use Modules\Loans\Models\LoanExtensionRequest;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Models\LoanMessage;
use Modules\Loans\Models\LoanNotification;
use Modules\Loans\Support\Availability;
use Modules\Loans\Support\LoanDocuments;
use Modules\Loans\Support\LoanNotifier;
use Modules\Loans\Support\LoanOrigins;
use Modules\Loans\Support\LoanPage;
use Modules\Loans\Support\LoanPageData;
use Modules\Loans\Support\LoansTable;
use Modules\Loans\Support\Reminders;
use Modules\Loans\Support\RowTree;
use Modules\Loans\Support\SignatureInput;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Loans: list, detail (with borrower page, chat and messages), form, confirm, extend, cancel, pin,
 * documents.
 */
class LoanController extends Controller
{
    /**
     * Display the list of loans, also as live update.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $table = new LoansTable($request);
        if ($table->wantsChanges()) {
            return $table->changesResponse();
        }

        return Inertia::render('Loans::Loans/Index', [
            'loans' => $table->scroll(),
            'statuses' => [['value' => 'open', 'label' => 'Offen (alles außer abgeschlossen)'], ['value' => 'overdue', 'label' => 'Überfällig'], ['value' => 'unread', 'label' => 'Ungelesene Nachricht'], ...LoanStatus::options()],
            'events' => Event::options(),
            'filters' => $request->only(['status', 'from', 'to', 'contact', 'event', 'archive']),
            'contact' => $request->integer('contact') ? Contact::find($request->integer('contact'))?->only(['id', 'name']) : null,
        ]);
    }

    /**
     * Display the form of a new loan. An event (times, borrower, responsible member), a day and an
     * item can be given as suggestion.
     */
    public function create(Request $request): Response
    {
        $event = Event::find($request->integer('event'));
        $day = $request->date('date') ?? now();

        return $this->form(null, [
            'kind' => LoanKind::External->value,
            'event_id' => $event?->id,
            'pickup_at' => ($event?->starts_at ?? $day->copy()->setTime(16, 0))->format('Y-m-d\TH:i'),
            'return_at' => ($event?->ends_at ?? $day->copy()->addDay()->setTime(12, 0))->format('Y-m-d\TH:i'),
            // the suggested borrower of the event and its responsible member (documentation/EVENTS.md)
            'responsible' => $event?->responsible_contact_id ? Contact::find($event->responsible_contact_id)?->summary(true) : null,
            'responsible_user_id' => $event?->responsible_user_id,
            'borrower' => null,
            'item_id' => $request->integer('item') ?: null,
        ]);
    }

    /**
     * Create a loan as draft; an item from the scan tab becomes its first position.
     */
    public function store(Request $request, SaveLoan $saveLoan, ChangePositions $positions): RedirectResponse
    {
        $loan = $saveLoan->handle($request->user(), null, $this->validated($request));

        if ($item = Item::find($request->integer('item_id'))) {
            $positions->add($loan, $item);
        }

        return to_route('loans.show', $loan)->with('success', "{$loan->number} wurde angelegt.");
    }

    /**
     * Display a loan with its positions, availability and documents.
     */
    public function show(Request $request, Loan $loan, Availability $availability, LoanDocuments $documents, ConfirmLoan $confirmLoan, LoanPage $page, LoanPageData $pageData): Response
    {
        $loan->load(['borrower.council', 'responsible.council', 'responsible.faculty.council', 'borrower.faculty.council', 'responsibleUser', 'issuer', 'event', 'creator', 'archiver', 'documents.signatures']);
        $canManage = $request->user()->can('loans.manage');
        $checks = $this->checks($loan, $availability);
        // signed papers carry contact data and signatures: only for those who issue or manage
        $documentsVisible = self::canSeeDocuments($request->user());

        return Inertia::render('Loans::Loans/Show', [
            // "Verbraucht" or "Ausmustern" of pieces of a bulk position before the issue
            'takeOffReasons' => $this->takeOffReasons(),
            'positionsEditable' => $this->positionsEditable($request, $loan),
            'loan' => [
                ...$loan->summary(),
                ...$loan->only(['purpose', 'notes', 'cancelled_reason', 'defects_note']),
                'kind_label' => $loan->kind->label(),
                // a deleted contact: only its name, kept as text
                'borrower' => $loan->borrower?->summary($canManage) ?? ($loan->borrower_name ? ['id' => null, 'name' => $loan->borrower_name] : null),
                'responsible' => $loan->isInternal() ? ['id' => null, 'name' => $loan->responsibleUser?->name] : ($loan->responsible?->summary($canManage) ?? ($loan->responsible_name ? ['id' => null, 'name' => $loan->responsible_name] : null)),
                'issuer' => $loan->issuer?->name,
                'creator' => $loan->creator?->name,
                'event' => $loan->event?->only(['id', 'name']),
                'confirmed_at' => $loan->confirmed_at?->toIso8601String(),
                'issued_at' => $loan->issued_at?->toIso8601String(),
                'returned_at' => $loan->returned_at?->toIso8601String(),
                'inspected_at' => $loan->inspected_at?->toIso8601String(),
                'cancelled_at' => $loan->cancelled_at?->toIso8601String(),
                'defects_closed_at' => $loan->defects_closed_at?->toIso8601String(),
                'archived_at' => $loan->archived_at?->toIso8601String(),
                'archiver' => $loan->archiver?->name,
                'archivable' => $loan->isArchivable(),
                // the pin is only for members who manage loans
                'pack_pin' => $canManage && in_array($loan->status, LoanStatus::reserving(), true) ? $loan->pack_pin : null,
            ],
            // e.g. the request of the public page the loan came from
            'origins' => app(LoanOrigins::class)->of($loan),
            'positions' => $this->positions($loan, $checks),
            // still missing after the return, with box contents
            'missing' => $loan->loanItems()->stillMissing()->with('missingItem', 'item')->get()->map(fn (LoanItem $row) => [
                'id' => $row->id,
                'number' => ($row->missingItem ?? $row->item)->number,
                'name' => $row->item->name,
                'quantity' => $row->missing_quantity,
                'unit' => $row->item->unit,
            ]),
            'contents' => $documents->positions($loan),
            'problems' => $loan->status === LoanStatus::Draft ? [...$confirmLoan->responsibleProblems($loan), ...$availability->problems($loan)] : [],
            'documents' => ! $documentsVisible ? [] : $loan->documents->map(fn (LoanDocument $document) => [
                'id' => $document->id,
                'type' => $document->type->value,
                'label' => $document->type->label(),
                'created_at' => $document->created_at->toIso8601String(),
                'unchanged' => $document->type === DocumentType::PaperScan ? null : $document->isUnchanged(),
                'hash' => $document->hash,
                'unchecked' => (bool) ($document->snapshot['unchecked'] ?? false),
                'signatures' => SignatureInput::summaries($document),
                'url' => route('loans.document', [$loan, $document], absolute: false),
            ]),
            'pendingStow' => StowItem::pending()->where('loan_id', $loan->id)->count(),
            // rest of a partial issue that may still leave, or that missed its time
            'hasRest' => IssueLoan::hasRest($loan),
            'restExpired' => IssueLoan::restExpired($loan),
            // borrower page, chat and messages: for those who manage loans
            'borrowerPage' => $canManage && LoanPage::exists($loan) ? $this->page($loan, $page, $pageData) : null,
        ]);
    }

    /**
     * Borrower page of a loan on its page in Stocks: link with code, state, chat, open extension
     * request and the log of messages.
     *
     * @return array<string, mixed>
     */
    private function page(Loan $loan, LoanPage $page, LoanPageData $pageData): array
    {
        $url = LoanPage::url($loan);

        return [
            'url' => $url,
            'qr' => QrCode::svg($url, 200),
            'open' => $page->isOpen($loan),
            'blocked' => $loan->access_blocked_at !== null,
            'expires_at' => $page->expiresAt($loan)?->toIso8601String(),
            'days_after_close' => (int) app(Settings::class)->get('loans.page_days_after_close', 30),
            'push_devices' => $loan->pushSubscriptions()->count(),
            'messages' => $pageData->messages($loan, 0, 'staff', auth()->id()),
            'unread' => $loan->messages()->where('sender', LoanMessage::CONTACT)->whereNull('read_by_staff_at')->count(),
            'extension' => $loan->extensionRequests()->where('status', LoanExtensionRequest::OPEN)->first()?->summary(),
            'log' => $loan->notificationLog()->with('sender')->limit(100)->get()->map(fn (LoanNotification $row) => [
                'id' => $row->id,
                'type' => $row->type,
                'label' => self::messageLabel($row->type).($row->stage ? " (Stufe {$row->stage})" : ''),
                'channel' => $row->channel,
                'recipient' => $row->recipient,
                'sent_by' => $row->sender?->name,
                'sent_at' => $row->sent_at->toIso8601String(),
            ]),
            'reminders' => collect(Reminders::MANUAL)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'has_email' => filled($loan->routeNotificationForMail()),
        ];
    }

    /**
     * German name of a message type of the log.
     */
    public static function messageLabel(string $type): string
    {
        return [
            'confirmed' => 'Buchung bestätigt', 'pickup_reminder' => 'Erinnerung Abholung', 'issued' => 'Ausgabe erfolgt',
            'return_reminder' => 'Erinnerung Rückgabe', 'overdue' => 'Überfällig', 'overdue_staff' => 'Überfällig (an den FSR)',
            'chat' => 'Neue Chat-Nachricht', 'chat_staff' => 'Neue Chat-Nachricht (an den FSR)', 'extension_requested' => 'Verlängerung angefragt',
            'extension_decided' => 'Verlängerung entschieden', 'returned' => 'Rückgabe gebucht', 'defect' => 'Mangel gemeldet', 'cancelled' => 'Storniert',
        ][$type] ?? $type;
    }

    /**
     * The loan in short for a window (json): positions with their defects, what is still missing,
     * and the steps the person may take here. Used on the kiosk, which has no loan page.
     */
    public function details(Request $request, Loan $loan): JsonResponse
    {
        $loan->load(['responsible', 'responsibleUser', 'borrower']);
        $user = $request->user();
        $openDefects = $loan->status === LoanStatus::ClosedWithDefects && $loan->defects_closed_at === null;

        return response()->json([
            'loan' => [
                ...$loan->summary(),
                'returned_at' => $loan->returned_at?->toIso8601String(),
                'defects_note' => $loan->defects_note,
                'open_defects' => $openDefects,
            ],
            'rows' => RowTree::flatten($loan->loanItems()->with(['item'])->get(), fn (LoanItem $row) => [
                'state' => $row->return_state?->value,
                'state_label' => $row->return_state?->label(),
                'note' => $row->return_note,
                'returned' => $row->returned_at !== null,
                'issued' => $row->issued_at !== null,
                'issue_defect' => $row->issueDefect(),
            ]),
            'missing' => $loan->loanItems()->stillMissing()->with('missingItem', 'item')->get()->map(fn (LoanItem $row) => [
                'id' => $row->id,
                'number' => ($row->missingItem ?? $row->item)->number,
                'name' => $row->missing_quantity > 0 ? "{$row->missing_quantity} {$row->item->unit} {$row->item->name}" : $row->item->name,
            ]),
            'can_found' => $user->can('loans.issue') && Surface::has('loans.missing.found'),
            'can_close_defects' => $openDefects && $user->can('loans.cancel') && Surface::has('loans.close-defects'),
            'return_href' => $loan->status === LoanStatus::Issued && $user->can('loans.issue') ? Surface::link('loans.return.show', [$loan, 'return']) : null,
            'issue_href' => IssueLoan::hasRest($loan) && $user->can('loans.issue') ? Surface::link('loans.issue', $loan) : null,
            'inspect_href' => $loan->status === LoanStatus::ReturnedUnchecked && $user->can('loans.issue') ? Surface::link('loans.return.show', [$loan, 'inspect']) : null,
            'href' => Surface::link('loans.show', $loan),
        ]);
    }

    /**
     * Display the form of a loan, with its positions (they change at once, apart from the form).
     */
    public function edit(Request $request, Loan $loan, Availability $availability): Response
    {
        $loan->load(['borrower.council', 'responsible.council', 'responsible.faculty.council', 'borrower.faculty.council']);

        return $this->form($loan, [
            ...$loan->only(['id', 'number', 'event_id', 'responsible_user_id', 'purpose', 'notes']),
            'kind' => $loan->kind->value,
            'status' => $loan->status->value,
            'pickup_at' => $loan->pickup_at->format('Y-m-d\TH:i'),
            'return_at' => $loan->return_at->format('Y-m-d\TH:i'),
            'responsible' => $loan->responsible?->summary(true),
            'borrower' => $loan->borrower?->summary(true),
            'item_id' => null,
        ], [
            'summary' => $loan->summary(),
            'positions' => $this->positions($loan, $this->checks($loan, $availability)),
            'takeOffReasons' => $this->takeOffReasons(),
            'positionsEditable' => $this->positionsEditable($request, $loan),
        ]);
    }

    /**
     * Change a loan.
     */
    public function update(Request $request, Loan $loan, SaveLoan $saveLoan): RedirectResponse
    {
        $saveLoan->handle($request->user(), $loan, $this->validated($request));

        return to_route('loans.show', $loan)->with('success', "{$loan->number} wurde gespeichert.");
    }

    /**
     * Delete a draft. Other loans are cancelled instead, so their history stays.
     */
    public function destroy(Loan $loan): RedirectResponse
    {
        if ($loan->status !== LoanStatus::Draft) {
            throw ValidationException::withMessages(['loan' => 'Nur Entwürfe lassen sich löschen. Bestätigte Buchungen werden storniert.']);
        }
        $loan->delete();

        return to_route('loans.index')->with('success', "{$loan->number} wurde gelöscht.");
    }

    /**
     * Confirm a draft.
     */
    public function confirm(Request $request, Loan $loan, ConfirmLoan $confirmLoan): RedirectResponse
    {
        // the mail with link and pack pin can be left out in the dialog
        $confirmLoan->handle($loan, $request->boolean('notify', true));

        return back()->with('success', "{$loan->number} ist bestätigt, die Gegenstände sind reserviert.");
    }

    /**
     * Give an issued loan a later return time.
     */
    public function extend(Request $request, Loan $loan, ExtendLoan $extendLoan): RedirectResponse
    {
        $validated = $request->validate(['return_at' => ['required', 'date']]);
        $extendLoan->handle($loan, Carbon::parse($validated['return_at']));

        return back()->with('success', "{$loan->number} läuft jetzt bis {$loan->return_at->format('d.m.Y, H:i')} Uhr.");
    }

    /**
     * Cancel a loan with a reason.
     */
    public function cancel(Request $request, Loan $loan, CancelLoan $cancelLoan): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $cancelLoan->handle($loan, $validated['reason']);

        return back()->with('success', "{$loan->number} wurde storniert.");
    }

    /**
     * Archive a finished loan.
     */
    public function archive(Request $request, Loan $loan, ArchiveLoan $archiveLoan): RedirectResponse
    {
        $archiveLoan->archive($request->user(), $loan);

        return back()->with('success', "{$loan->number} ist im Archiv.");
    }

    /**
     * Archive several finished loans of the list at once; others are skipped.
     */
    public function archiveMany(Request $request, ArchiveLoan $archiveLoan): RedirectResponse
    {
        $validated = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']]);
        $loans = Loan::whereIn('id', $validated['ids'])->whereNull('archived_at')->whereIn('status', LoanStatus::finished())->get();
        foreach ($loans as $loan) {
            $archiveLoan->archive($request->user(), $loan);
        }

        return back()->with('success', $loans->count() === 1 ? '1 Buchung ist im Archiv.' : "{$loans->count()} Buchungen sind im Archiv.");
    }

    /**
     * Take a loan back out of the archive.
     */
    public function restore(Loan $loan, ArchiveLoan $archiveLoan): RedirectResponse
    {
        $archiveLoan->restore($loan);

        return back()->with('success', "{$loan->number} ist nicht mehr im Archiv.");
    }

    /**
     * Close the defects of a loan with a note.
     */
    public function closeDefects(Request $request, Loan $loan, ReturnLoan $returnLoan): RedirectResponse
    {
        $validated = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $returnLoan->closeDefects($request->user(), $loan, $validated['note']);

        return back()->with('success', 'Die Mängel sind abgeschlossen.');
    }

    /**
     * Set a new pack pin: a random one, or the given six digits.
     */
    public function pin(Request $request, Loan $loan): RedirectResponse
    {
        $validated = $request->validate(['pin' => ['nullable', 'digits:6']]);
        if (! in_array($loan->status, LoanStatus::reserving(), true)) {
            throw ValidationException::withMessages(['pin' => 'Die Pack-PIN gilt nur für bestätigte und ausgegebene Buchungen.']);
        }

        $loan->forceFill(['pack_pin' => $validated['pin'] ?? ConfirmLoan::randomPin()])->save();

        return back()->with('success', 'Die Pack-PIN wurde neu gesetzt.');
    }

    /**
     * Download the booking confirmation with the pack pin.
     */
    public function confirmation(Request $request, Loan $loan, LoanDocuments $documents): HttpResponse
    {
        abort_unless($request->user()->can('loans.manage') && $loan->status !== LoanStatus::Draft && $loan->status !== LoanStatus::Cancelled, 404);

        return $this->download($documents->confirmation($loan), "Buchungsbestätigung {$loan->number}.pdf");
    }

    /**
     * Download a document: the pdf of what was signed, or the scan of a paper.
     */
    public function document(Request $request, Loan $loan, LoanDocument $document, LoanDocuments $documents): HttpResponse
    {
        abort_unless(self::canSeeDocuments($request->user()), 403);

        if ($document->type === DocumentType::PaperScan) {
            return Storage::disk('s3')->download($document->path, "Unterschriebenes Blatt {$loan->number}.".pathinfo($document->path, PATHINFO_EXTENSION));
        }

        return $this->download($documents->pdf($document), "{$document->type->label()} {$loan->number}.pdf");
    }

    /**
     * Page to add an item from the scan tab: open loans with the availability of the item.
     */
    public function addItem(Item $item, Availability $availability): Response
    {
        $loans = Loan::whereIn('status', [LoanStatus::Draft, LoanStatus::Confirmed])->where('return_at', '>', now())
            ->with(['responsible', 'responsibleUser', 'borrower'])->orderBy('pickup_at')->limit(50)->get();

        return Inertia::render('Loans::Loans/AddItem', [
            'item' => [
                ...$item->only(['id', 'number', 'name', 'quantity', 'unit']),
                'kind' => $item->kind->value,
                // bulk item: its places with pieces; the chosen one is where the issue takes them
                'stocks' => $item->isBulk() ? $item->stocks()->where('quantity', '>', 0)->get()->map(fn (ItemStock $stock) => $stock->summary())->values() : [],
            ],
            // place given by "Einpacken" (?from=…)
            'from' => request()->query('from'),
            'problem' => $availability->problemOf($item->load('condition')),
            'loans' => $loans->map(fn (Loan $loan) => [
                ...$loan->summary(),
                'check' => $availability->check($item, 1, $loan->pickup_at, $loan->return_at, $loan),
                'contains' => $loan->loanItems()->where('item_id', $item->id)->exists(),
            ]),
        ]);
    }

    /**
     * Numbers for the dashboard tile (json).
     */
    public function stats(Request $request): JsonResponse
    {
        $today = [now()->startOfDay(), now()->endOfDay()];
        $stats = [
            'pickup_today' => Loan::where('status', LoanStatus::Confirmed)->whereBetween('pickup_at', $today)->count(),
            'return_today' => Loan::where('status', LoanStatus::Issued)->whereBetween('return_at', $today)->count(),
            'overdue' => Loan::overdue()->with('responsible', 'responsibleUser', 'borrower')->orderBy('return_at')->limit(5)->get()->map(fn (Loan $loan) => $loan->summary()),
            'overdue_count' => Loan::overdue()->count(),
        ];

        if ($request->user()->can('loans.issue')) {
            $stats['unchecked'] = Loan::where('status', LoanStatus::ReturnedUnchecked)->count();
            $stats['defects'] = Loan::where('status', LoanStatus::ClosedWithDefects)->whereNull('defects_closed_at')->count();
            $stats['not_stowed'] = StowItem::pending()->count();
        }
        if ($request->user()->can('loans.manage')) {
            $stats['unread_messages'] = LoanNotifier::unreadCount();
            $stats['open_extensions'] = LoanExtensionRequest::where('status', LoanExtensionRequest::OPEN)->count();
        }

        return response()->json($stats);
    }

    /**
     * Form of a loan.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $extra  props beside the form, e.g. the positions of a loan
     */
    private function form(?Loan $loan, array $values, array $extra = []): Response
    {
        return Inertia::render('Loans::Loans/Form', [
            ...$extra,
            'loan' => $values,
            'isNew' => $loan === null,
            'kinds' => LoanKind::options(),
            'events' => Event::options(),
            'councils' => Council::options(),
            'members' => User::where('is_disabled', false)->orderBy('firstname')->get()->map(fn (User $user) => ['value' => $user->id, 'label' => $user->name]),
        ]);
    }

    /**
     * Validated fields of the form.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', Rule::enum(LoanKind::class)],
            'borrower_contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'responsible_contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'responsible_user_id' => ['nullable', 'required_if:kind,internal', 'integer', 'exists:users,id'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'pickup_at' => ['required', 'date'],
            'return_at' => ['required', 'date'],
            'purpose' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }

    /**
     * Availability of the positions that can still change, by loan item id.
     *
     * @return array<int, array<string, mixed>>
     */
    private function checks(Loan $loan, Availability $availability): array
    {
        return $this->positionsChange($loan) ? $availability->forLoan($loan) : [];
    }

    /**
     * Check if the positions of a loan can still change: all of them until the issue, then the rest
     * until the return time (ChangePositions).
     */
    private function positionsChange(Loan $loan): bool
    {
        return $loan->status->isOpen() || ($loan->status === LoanStatus::Issued && ! $loan->return_at->isPast());
    }

    /**
     * Check if the person may change the positions of the loan now.
     */
    private function positionsEditable(Request $request, Loan $loan): bool
    {
        return $request->user()->can('loans.manage') && $this->positionsChange($loan);
    }

    /**
     * Reasons to take pieces of a bulk position off before the issue ("verbraucht", "ausmustern").
     *
     * @return list<array{value: string, label: string}>
     */
    private function takeOffReasons(): array
    {
        return array_values(array_filter(RetireReason::options(), fn (array $option) => $option['value'] !== RetireReason::Merged->value));
    }

    /**
     * Positions with item data, availability, contents of boxes and the state of issue and return.
     *
     * @param  array<int, array<string, mixed>>  $checks
     * @return list<array<string, mixed>>
     */
    private function positions(Loan $loan, array $checks): array
    {
        return $loan->positions()->with(['item.condition', 'boxChecks'])->get()->map(fn (LoanItem $position) => [
            'id' => $position->id,
            'item' => [...$position->item->only(['id', 'number']), 'name' => $position->item->name, 'unit' => $position->item->unit, 'kind' => $position->item->kind->value, 'is_container' => $position->item->is_container, 'stock' => $position->item->quantity, 'consumable' => $position->item->isBulk() && ItemUnit::isConsumable($position->item->unit)],
            'quantity' => $position->quantity,
            'condition' => $position->condition_at_issue ?? $position->item->condition->name,
            'check' => $checks[$position->id] ?? null,
            'checked_at' => $position->checked_at?->toIso8601String(),
            'issued_at' => $position->issued_at?->toIso8601String(),
            'issue_defect' => $position->issueDefect(),
            'returned_at' => $position->returned_at?->toIso8601String(),
            'return_state' => $position->returned_at ? ($position->return_state ?? ReturnState::Ok)->label() : $position->return_state?->label(),
            'return_note' => $position->return_note,
            'return_defect' => $position->return_state !== null && $position->return_state !== ReturnState::Ok,
            // consumables used up during the loan, counted at the return
            'consumed_quantity' => $position->consumed_quantity,
            'stowed_at' => $position->stowed_at?->toIso8601String(),
            'box_checks' => $position->boxChecks->map(fn ($check) => ['name' => $check->name, 'checked_at' => $check->checked_at->toIso8601String(), 'ticked' => count($check->ticks), 'total' => $check->total]),
        ])->all();
    }

    /**
     * Check if a person may see the signed papers of a loan (contract, lists, receipts, scans and
     * signatures): those who issue or manage loans, not everyone who may look at loans.
     */
    public static function canSeeDocuments(User $user): bool
    {
        return $user->canAny(['loans.issue', 'loans.manage']);
    }

    /**
     * A pdf as download.
     */
    private function download(string $pdf, string $name): HttpResponse
    {
        return response($pdf, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.addcslashes($name, '"\\').'"',
        ]);
    }
}

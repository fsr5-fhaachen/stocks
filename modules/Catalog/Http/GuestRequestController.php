<?php

namespace Modules\Catalog\Http;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Actions\ConfirmRequest;
use Modules\Catalog\Actions\SubmitRequest;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Notifications\ConfirmRequestNotification;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Faculty;
use Modules\Loans\Support\LoanPage;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Requests of guests (documentation/CATALOG.md#anfrage): the form, sending it (with spam
 * protection), and the one link of a request that confirms the e-mail, shows the status and leads
 * to the borrower page once the loan was confirmed.
 *
 * Spam protection without third parties: a hidden field ("website") that people leave empty, a
 * minimum time between loading and sending (signed time in the form), and rate limits per address
 * and e-mail. Bots get the same answer as people, but nothing is stored.
 */
class GuestRequestController extends Controller
{
    /**
     * Seconds a person needs at least to fill in the form.
     *
     * @var int
     */
    public const MIN_SECONDS = 3;

    /**
     * Sent requests per hour and address (many people can share the wifi of the university).
     *
     * @var int
     */
    public const REQUESTS_PER_HOUR = 5;

    /**
     * Sent requests per day and e-mail.
     *
     * @var int
     */
    public const REQUESTS_PER_DAY = 3;

    /**
     * The form. The positions and the time come from the browser (sessionStorage of the catalog).
     */
    public function create(Request $request, Settings $settings): Response
    {
        $portal = $this->portal($request);

        return Inertia::render('Catalog::Request', [
            'portal' => ['key' => $portal->value, 'label' => $portal->label(), 'path' => $portal->path()],
            // public: a faculty or "extern"; councils: their council
            'faculties' => $portal === Portal::Public ? Faculty::options() : [],
            'councils' => $portal === Portal::Councils ? array_map(fn (array $council) => ['value' => $council['value'], 'label' => $council['label']], Council::options()) : [],
            'privacyUrl' => $settings->get('legal.privacy_url'),
            'started' => Crypt::encryptString((string) now()->getTimestamp()),
        ]);
    }

    /**
     * Send the request: store it unconfirmed and mail the confirmation link.
     */
    public function store(Request $request, SubmitRequest $submit): RedirectResponse
    {
        $portal = $this->portal($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:50'],
            'purpose' => ['required', 'string', 'max:200'],
            'free_text' => ['nullable', 'string', 'max:5000'],
            'pickup_at' => ['required', 'date', 'after:now', 'before:+2 years'],
            'return_at' => ['required', 'date', 'after:pickup_at'],
            'items' => ['array', 'max:50'],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.box' => ['nullable', 'integer'],
            'privacy' => ['accepted'],
            ...($portal === Portal::Public ? [
                'is_external' => ['boolean'],
                'faculty_id' => ['nullable', 'required_unless:is_external,true,1', 'prohibited_if:is_external,true,1', 'integer', Rule::in(array_column(Faculty::options(), 'value'))],
            ] : [
                'council_id' => ['required', 'integer', Rule::in(array_column(Council::options(), 'value'))],
            ]),
        ], [
            'privacy.accepted' => 'Bitte stimme der Datenschutzerklärung zu.',
            'faculty_id.required_unless' => 'Wähle deine Fachschaft oder „Extern“.',
            'pickup_at.after' => 'Die Abholung muss in der Zukunft liegen.',
            'items.max' => 'Eine Anfrage hat höchstens :max Zeilen.',
            'return_at.after' => 'Die Rückgabe muss nach der Abholung liegen.',
        ], [
            'name' => 'Name', 'email' => 'E-Mail', 'phone' => 'Telefon', 'purpose' => 'Zweck', 'free_text' => 'Freitext',
            'pickup_at' => 'Abholung', 'return_at' => 'Rückgabe', 'faculty_id' => 'Fachschaft', 'council_id' => 'Fachschaftsrat',
        ]);

        // the same answer for bots, but nothing is stored or sent
        if (filled($request->input('website')) || ! $this->tookLongEnough((string) $request->input('started'))) {
            return to_route('catalog.request.sent');
        }
        $limits = $this->limits($request, $validated['email']);

        if ($portal === Portal::Public) {
            $validated['is_external'] = $request->boolean('is_external');
            if (! $validated['is_external'] && ($faculty = Faculty::find($validated['faculty_id']))) {
                $validated['council_id'] = $faculty->council_id;
            }
        }
        [$catalogRequest, $token] = $submit->handle($portal, $validated);
        // counted only now: a request that failed its checks costs no try
        foreach ($limits as $key => [, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
        // for "Mail erneut senden" on the next page; the token is not in any link the guest has yet
        $request->session()->put('catalog.sent', ['id' => $catalogRequest->id, 'token' => Crypt::encryptString($token)]);

        return to_route('catalog.request.sent');
    }

    /**
     * Page after sending: "check your mails", with the address the mail went to.
     */
    public function sent(Request $request): Response
    {
        $sent = $this->sentRequest($request);

        return Inertia::render('Catalog::Sent', [
            'email' => $sent?->status === RequestStatus::Unconfirmed ? $sent->email : null,
        ]);
    }

    /**
     * The link of a request: confirms it on the first visit, then shows its status; once the loan
     * was confirmed it leads to the borrower page.
     */
    public function show(CatalogRequest $catalogRequest, string $token, ConfirmRequest $confirm): Response|RedirectResponse|HttpResponse
    {
        abort_unless($catalogRequest->hasToken($token), 404);
        $confirm->handle($catalogRequest);
        $catalogRequest->load('items', 'loan', 'faculty.council', 'council');

        if ($catalogRequest->loan && LoanPage::exists($catalogRequest->loan)) {
            return Inertia::location(LoanPage::url($catalogRequest->loan));
        }

        return Inertia::render('Catalog::RequestShow', [
            'request' => [
                'number' => $catalogRequest->number,
                'status' => $catalogRequest->status->value,
                'status_label' => $catalogRequest->status->label(),
                'portal' => $catalogRequest->portal->label(),
                'name' => $catalogRequest->name,
                'affiliation' => $catalogRequest->affiliation(),
                'purpose' => $catalogRequest->purpose,
                'free_text' => $catalogRequest->free_text,
                'pickup_at' => $catalogRequest->pickup_at->toIso8601String(),
                'return_at' => $catalogRequest->return_at->toIso8601String(),
                'decline_reason' => $catalogRequest->status === RequestStatus::Declined ? $catalogRequest->decline_reason : null,
                'items' => $catalogRequest->items->map(fn ($position) => ['name' => $position->name, 'quantity' => $position->quantity])->values(),
            ],
            'justConfirmed' => $catalogRequest->confirmed_at?->gt(now()->subMinute()) ?? false,
        ])->toResponse(request())->withHeaders(['X-Robots-Tag' => 'noindex, nofollow']);
    }

    /**
     * Send the confirmation mail of the request just sent in this browser again, to its address.
     */
    public function resend(Request $request): RedirectResponse
    {
        $sent = $this->sentRequest($request);
        if ($sent?->status === RequestStatus::Unconfirmed) {
            $token = Crypt::decryptString($request->session()->get('catalog.sent')['token']);
            Notification::route('mail', $sent->email)->notify(new ConfirmRequestNotification($sent, $sent->url($token)));
        }

        return back()->with('success', 'Die Mail wurde noch einmal verschickt.');
    }

    /**
     * The request sent last in this browser session, null if there is none.
     */
    private function sentRequest(Request $request): ?CatalogRequest
    {
        $sent = $request->session()->get('catalog.sent');

        return is_array($sent) ? CatalogRequest::find($sent['id'] ?? 0) : null;
    }

    /**
     * Limits of sent requests (not tries with mistakes): REQUESTS_PER_HOUR per address,
     * REQUESTS_PER_DAY per e-mail ("+tag" and dots of the local part ignored). Throws when one is
     * reached; the caller counts the request once it was stored.
     *
     * @return array<string, array{0: int, 1: int}> key => [max, seconds]
     *
     * @throws ValidationException
     */
    private function limits(Request $request, string $email): array
    {
        $keys = [
            'catalog-request:ip:'.$request->ip() => [self::REQUESTS_PER_HOUR, 3600],
            'catalog-request:email:'.$this->mailbox($email) => [self::REQUESTS_PER_DAY, 86400],
        ];
        foreach ($keys as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['email' => 'Von hier kamen gerade viele Anfragen. Bitte versuch es später noch einmal oder schreib uns direkt.']);
            }
        }

        return $keys;
    }

    /**
     * The mailbox of an address for the limit: "Anna.Muster+1@example.com" → "annamuster@example.com".
     */
    private function mailbox(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', mb_strtolower(trim($email)), 2), 2, '');

        return str_replace('.', '', explode('+', $local)[0]).'@'.$domain;
    }

    /**
     * Check the signed loading time of the form against the minimum time.
     */
    private function tookLongEnough(string $started): bool
    {
        try {
            $time = (int) Crypt::decryptString($started);
        } catch (DecryptException) {
            return false;
        }

        $seconds = now()->getTimestamp() - $time;

        // a form older than a day is a copied one (bots reuse the field)
        return $seconds >= self::MIN_SECONDS && $seconds <= 86400;
    }

    private function portal(Request $request): Portal
    {
        return $request->attributes->get('catalog.portal');
    }
}

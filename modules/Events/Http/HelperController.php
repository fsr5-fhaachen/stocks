<?php

namespace Modules\Events\Http;

use App\Http\Controllers\Controller;
use App\Support\Branding;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Events\Actions\RegisterHelper;
use Modules\Events\Models\Event;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\HelperMails;
use Modules\Events\Support\HelperNames;
use Modules\Events\Support\HelpersData;
use Modules\Events\Support\SignupLink;

/**
 * Tab "Helfende" of an event (documentation/EVENTS.md#helfende): the signup link with its code and
 * settings, the list of helpers, adding one by hand, editing, deleting, a new personal link and
 * sending it by mail. Names and addresses only for those who may change the shift plan.
 */
class HelperController extends Controller
{
    /**
     * Link mails per helper and hour sent by the organizers.
     *
     * @var int
     */
    public const LINK_MAILS_PER_HOUR = 5;

    public function __construct(private readonly HelpersData $data) {}

    public function show(Request $request, Event $event): JsonResponse
    {
        return response()->json($this->data->for($event, $request->user()));
    }

    /**
     * Link on or off, deadline, welcome text, co-workers shown.
     */
    public function saveLink(Request $request, Event $event): JsonResponse
    {
        $plan = $this->plan($event);
        $validated = $request->validate([
            'link_enabled' => ['required', 'boolean'],
            'signup_closes_at' => ['nullable', 'date'],
            'intro' => ['nullable', 'string', 'max:2000'],
            'show_names' => ['required', 'boolean'],
        ], attributes: ['signup_closes_at' => 'Anmeldeschluss', 'intro' => 'Begrüßung']);
        $plan->forceFill([
            'link_enabled' => $request->boolean('link_enabled'),
            'signup_closes_at' => $validated['signup_closes_at'] ?? null,
            'intro' => filled($validated['intro'] ?? null) ? trim($validated['intro']) : null,
            'show_names' => $request->boolean('show_names'),
        ])->save();

        return $this->answer($request, $event, 'Gespeichert.');
    }

    /**
     * "Neu ausstellen": the old link and its printed codes stop working.
     */
    public function reissueLink(Request $request, Event $event): JsonResponse
    {
        $plan = $this->plan($event);
        $plan->forceFill(['link_version' => $plan->link_version + 1])->save();

        return $this->answer($request, $event, 'Der neue Link gilt ab sofort.');
    }

    public function qr(Event $event): Response
    {
        $plan = $this->plan($event);

        return response(SignupLink::qr($plan, 600), headers: [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.addcslashes("Anmeldung {$event->name}.svg", '"\\').'"',
        ]);
    }

    /**
     * Poster with the code of the link, to hang up ("Aushang").
     */
    public function poster(Event $event, Branding $branding): Response
    {
        $plan = $this->plan($event);
        $logo = $branding->pngFor($branding->printKind());
        $pdf = Pdf::setPaper('a4')->loadView('events::pdf.signup-poster', [
            'event' => $event,
            'plan' => $plan,
            'url' => SignupLink::url($plan),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(SignupLink::qr($plan, 400)),
            'logo' => $logo !== null ? 'data:image/png;base64,'.base64_encode($logo) : null,
        ])->output();

        return response($pdf, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.addcslashes("Aushang {$event->name}.pdf", '"\\').'"',
        ]);
    }

    /**
     * "Person nachtragen": e-mail and department are optional here.
     */
    public function store(Request $request, Event $event, RegisterHelper $register): JsonResponse
    {
        $plan = $this->plan($event);
        $helper = $register->handle($plan, $this->validated($request), $request->user());

        return $this->answer($request, $event, "{$helper->name} ist eingetragen.");
    }

    public function update(Request $request, Event $event, int $helper): JsonResponse
    {
        $plan = $this->plan($event);
        $helper = $this->helper($plan, $helper);
        $validated = $this->validated($request);
        $name = HelperNames::clean($validated['name']);
        if ($plan->helpers()->where('name_key', HelperNames::key($name))->whereKeyNot($helper->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'Diesen Namen gibt es in diesem Plan schon.']);
        }
        $helper->fill([...$validated, 'name' => $name, 'email' => filled($validated['email'] ?? null) ? mb_strtolower(trim($validated['email'])) : null]);
        $helper->name_key = HelperNames::key($name);
        $helper->save();

        return $this->answer($request, $event, 'Gespeichert.');
    }

    /**
     * Delete one helper, or several ("Ausgewählte löschen", e.g. after a flood of spam).
     */
    public function destroy(Request $request, Event $event, ?int $helper = null): JsonResponse
    {
        $plan = $this->plan($event);
        $ids = $helper !== null ? [$helper] : $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids'];
        $deleted = $plan->helpers()->whereKey($ids)->get()->each->delete()->count();

        return $this->answer($request, $event, $deleted === 1 ? '1 Person gelöscht.' : "{$deleted} Personen gelöscht.");
    }

    /**
     * "Neuer Link": the old personal link stops working.
     */
    public function reissue(Request $request, Event $event, int $helper): JsonResponse
    {
        $helper = $this->helper($this->plan($event), $helper);
        $helper->forceFill(['access_version' => $helper->access_version + 1])->save();

        return $this->answer($request, $event, "{$helper->name} hat einen neuen Link.");
    }

    /**
     * "Link per Mail schicken": only to the address of the helper.
     */
    public function sendLink(Request $request, Event $event, int $helper, HelperMails $mails): JsonResponse
    {
        $helper = $this->helper($this->plan($event), $helper);
        if (blank($helper->email)) {
            throw ValidationException::withMessages(['email' => "{$helper->name} hat keine E-Mail-Adresse."]);
        }
        if (! $mails->canSend()) {
            throw ValidationException::withMessages(['email' => 'Es ist kein Mailserver eingerichtet.']);
        }
        $key = 'shift-helper-link:'.$helper->id;
        if (RateLimiter::tooManyAttempts($key, self::LINK_MAILS_PER_HOUR)) {
            throw ValidationException::withMessages(['email' => 'An diese Person ging gerade schon oft ein Link. Bitte später noch einmal.']);
        }
        RateLimiter::hit($key, 3600);
        $mails->sendLink($helper);

        return $this->answer($request, $event, "Der Link ist an {$helper->email} unterwegs.");
    }

    /**
     * @return array{name: string, email?: string|null, department?: string|null, note?: string|null}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, \Closure $fail) {
                if (HelperNames::hasControlCharacters((string) $value)) {
                    $fail('Der Name enthält ungültige Zeichen.');
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'department' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], attributes: ['name' => 'Name', 'email' => 'E-Mail-Adresse', 'department' => 'Fachbereich', 'note' => 'Hinweis']);
    }

    private function plan(Event $event): ShiftPlan
    {
        Gate::authorize('manageShifts', $event);
        $plan = $event->shiftPlan;
        abort_if($plan === null, 404);

        return $plan;
    }

    private function helper(ShiftPlan $plan, int $id): ShiftHelper
    {
        return $plan->helpers()->findOrFail($id);
    }

    private function answer(Request $request, Event $event, ?string $message = null): JsonResponse
    {
        return response()->json([...$this->data->for($event->refresh(), $request->user()), 'message' => $message]);
    }
}

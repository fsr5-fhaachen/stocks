<?php

namespace Modules\Events\Http\Public;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use App\Support\SpamGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Events\Actions\RegisterHelper;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\HelperLink;
use Modules\Events\Support\HelperMails;
use Modules\Events\Support\HelperNames;
use Modules\Events\Support\HelperPageData;
use Modules\Events\Support\SignupLink;

/**
 * The signup link of a shift plan (/schichten/{plan}/{token}, documentation/EVENTS.md#anmeldung):
 * name, e-mail and department, then on to the personal pages. A wrong token is a 404 like a plan
 * that does not exist; a closed link with the right token says so.
 */
class SignupController extends Controller
{
    /**
     * Signups per plan and hour (a whole lecture hall can share one address).
     *
     * @var int
     */
    public const SIGNUPS_PER_HOUR = 200;

    /**
     * Days the browser remembers the helper of a plan.
     *
     * @var int
     */
    public const COOKIE_DAYS = 180;

    public function show(Request $request, int $plan, string $token, Settings $settings): Response
    {
        $plan = $this->plan($plan, $token);
        $state = SignupLink::state($plan);
        if ($state !== SignupLink::OPEN) {
            return Inertia::render('Events::Public/Closed', [
                'event' => $plan->event->name,
                'contact' => $plan->event->responsibleUser?->name,
                'reason' => match ($state) {
                    SignupLink::DEADLINE => 'Der Anmeldeschluss ist vorbei.',
                    SignupLink::OVER => 'Die Veranstaltung ist vorbei.',
                    default => 'Die Anmeldung ist gerade nicht offen.',
                },
            ]);
        }

        $known = $this->rememberedHelper($request, $plan);
        $departments = (array) $settings->get('events.departments', []);

        return Inertia::render('Events::Public/Signup', [
            'plan' => HelperPageData::plan($plan),
            'known' => $known ? ['first_name' => explode(' ', $known->name)[0], 'url' => HelperLink::url($known)] : null,
            'departments' => array_values($departments),
            'privacyUrl' => $settings->get('legal.privacy_url'),
            'retentionDays' => (int) $settings->get('events.helper_retention_days', 90),
            'started' => SpamGuard::started(),
            'otherUrl' => route('events.signup.other', ['plan' => $plan->id, 'token' => $token]),
        ]);
    }

    /**
     * Sign up: store the helper, remember it in this browser, mail the personal link.
     */
    public function store(Request $request, int $plan, string $token, RegisterHelper $register, HelperMails $mails, Settings $settings): RedirectResponse
    {
        $plan = $this->plan($plan, $token);
        abort_unless(SignupLink::isOpen($plan), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, \Closure $fail) {
                if (HelperNames::hasControlCharacters((string) $value)) {
                    $fail('Der Name enthält ungültige Zeichen.');
                } elseif (count(explode(' ', HelperNames::clean((string) $value))) < 2) {
                    $fail('Bitte gib deinen Vor- und Nachnamen an.');
                }
            }],
            'email' => ['required', 'email:rfc', 'max:254'],
            'department' => ['required', 'string', Rule::in((array) $settings->get('events.departments', []))],
            'privacy' => ['accepted'],
        ], [
            'privacy.accepted' => 'Bitte stimme zu, dass deine Angaben für die Planung gespeichert werden.',
            'department.required' => 'Bitte wähle deinen Fachbereich.',
        ], ['name' => 'Name', 'email' => 'E-Mail-Adresse', 'department' => 'Fachbereich']);

        // bots get the page again without anything stored; people who were too fast a hint
        if (! SpamGuard::honeypotEmpty($request)) {
            return back();
        }
        if (! SpamGuard::tookLongEnough($request)) {
            throw ValidationException::withMessages(['name' => 'Bitte noch einmal absenden.']);
        }
        $limit = 'shift-signup-plan:'.$plan->id;
        if (RateLimiter::tooManyAttempts($limit, self::SIGNUPS_PER_HOUR)) {
            throw ValidationException::withMessages(['name' => 'Gerade melden sich sehr viele an. Bitte versuch es in ein paar Minuten noch einmal.']);
        }

        $helper = $register->handle($plan, $validated);
        RateLimiter::hit($limit, 3600);
        $mailed = $mails->sendLink($helper, afterSignup: true);

        Cookie::queue(Cookie::make(HelperLink::cookieName($plan->id), $helper->id.'|'.HelperLink::key($helper), self::COOKIE_DAYS * 1440, '/schichten', null, null, true, false, 'lax'));

        return redirect(HelperLink::url($helper, 'zeiten'))->with('helperMail', $mailed ? 'sent' : 'none');
    }

    /**
     * "Jemand anderes eintragen": forget the helper of this browser (on a shared computer).
     */
    public function other(int $plan, string $token): RedirectResponse
    {
        $plan = $this->plan($plan, $token);
        Cookie::queue(Cookie::forget(HelperLink::cookieName($plan->id), '/schichten'));

        return redirect(SignupLink::url($plan));
    }

    private function plan(int $id, string $token): ShiftPlan
    {
        $plan = ShiftPlan::with('event')->find($id);
        abort_unless($plan !== null && SignupLink::matches($plan, $token), 404);

        return $plan;
    }

    /**
     * Helper of the plan remembered in this browser, if its link is still the current one.
     */
    private function rememberedHelper(Request $request, ShiftPlan $plan): ?ShiftHelper
    {
        [$id, $key] = array_pad(explode('|', (string) $request->cookie(HelperLink::cookieName($plan->id)), 2), 2, '');
        $helper = ShiftHelper::where('shift_plan_id', $plan->id)->find((int) $id);

        return $helper && HelperLink::matches($helper, $key) ? $helper : null;
    }
}

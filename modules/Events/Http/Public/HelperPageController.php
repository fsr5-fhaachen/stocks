<?php

namespace Modules\Events\Http\Public;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Events\Actions\SaveAvailability;
use Modules\Events\Actions\SavePreferences;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\HelperLink;
use Modules\Events\Support\HelperPageData;
use Modules\Events\Support\ShiftCalendar;

/**
 * The personal pages of a helper (/schichten/ich/{helper}/{key}): free times, wishes and the
 * overview, and signing off ("Abmelden und meine Daten löschen"). Nothing of it goes into the
 * audit log (documentation/EVENTS.md#datenschutz).
 */
class HelperPageController extends Controller
{
    public function show(Request $request, int $helper, string $key, Settings $settings): Response
    {
        return $this->page($request, $this->helper($helper, $key), 'done', $settings);
    }

    public function times(Request $request, int $helper, string $key, Settings $settings): Response
    {
        return $this->page($request, $this->helper($helper, $key), 'times', $settings);
    }

    public function wishes(Request $request, int $helper, string $key, Settings $settings): Response
    {
        return $this->page($request, $this->helper($helper, $key), 'wishes', $settings);
    }

    /**
     * The own shifts as calendar file, once the plan is published.
     */
    public function calendar(int $helper, string $key, ShiftCalendar $calendar): HttpResponse
    {
        $helper = $this->helper($helper, $key);
        abort_unless($helper->plan->isPublished(), 404);

        return response($calendar->ics($helper), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="schichten.ics"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function saveTimes(Request $request, int $helper, string $key, SaveAvailability $save): RedirectResponse
    {
        $helper = $this->editable($request, $this->helper($helper, $key));
        $validated = $request->validate([
            'times' => ['present', 'array', 'max:2000'],
            'times.*.day' => ['required', 'integer'],
            'times.*.start' => ['required', 'integer', 'min:0', 'max:1800'],
            'times.*.end' => ['required', 'integer', 'min:5', 'max:1800'],
            'max_shifts' => ['nullable', 'integer', 'min:1', 'max:50'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['times.max' => 'Zu viele einzelne Zeiten.'], ['max_shifts' => 'Höchstens Schichten', 'note' => 'Hinweis an die Orga']);
        if ($validated['times'] === []) {
            throw ValidationException::withMessages(['times' => 'Markiere mindestens eine Zeit, in der du helfen kannst.']);
        }
        $save->handle($helper, $validated['times'], $validated['max_shifts'] ?? null, $validated['note'] ?? null);

        return redirect(HelperLink::url($helper, 'wuensche'));
    }

    public function saveWishes(Request $request, int $helper, string $key, SavePreferences $save): RedirectResponse
    {
        $helper = $this->editable($request, $this->helper($helper, $key));
        $validated = $request->validate([
            'levels' => ['present', 'array', 'max:'.ShiftPlan::MAX_SHIFTS],
            'levels.*' => ['integer', 'in:-1,0,1'],
        ]);
        $save->handle($helper, $validated['levels']);

        return redirect(HelperLink::url($helper))->with('success', 'Deine Angaben sind gespeichert.');
    }

    /**
     * Sign off: the helper and all its data are deleted at once.
     */
    public function destroy(int $helper, string $key): RedirectResponse
    {
        $helper = $this->helper($helper, $key);
        $planId = $helper->shift_plan_id;
        $helper->delete();
        Cookie::queue(Cookie::forget(HelperLink::cookieName($planId), '/schichten'));

        return redirect()->route('events.helper.gone');
    }

    /**
     * Page after signing off.
     */
    public function gone(): Response
    {
        return Inertia::render('Events::Public/Closed', [
            'event' => null,
            'contact' => null,
            'reason' => 'Du bist abgemeldet, deine Angaben sind gelöscht.',
        ]);
    }

    private function page(Request $request, ShiftHelper $helper, string $step, Settings $settings): Response
    {
        $plan = $helper->plan;

        return Inertia::render('Events::Public/Helper', [
            'plan' => HelperPageData::plan($plan),
            'helper' => HelperPageData::helper($helper),
            'step' => $step,
            'lockReason' => HelperPageData::lockReason($plan, $request->user()),
            'mail' => $request->session()->get('helperMail'),
            'retentionDays' => (int) $settings->get('events.helper_retention_days', 90),
        ]);
    }

    private function editable(Request $request, ShiftHelper $helper): ShiftHelper
    {
        if (($reason = HelperPageData::lockReason($helper->plan, $request->user())) !== null) {
            throw ValidationException::withMessages(['times' => $reason]);
        }

        return $helper;
    }

    private function helper(int $id, string $key): ShiftHelper
    {
        $helper = ShiftHelper::with('plan.event')->find($id);
        abort_unless($helper !== null && HelperLink::matches($helper, $key), 404);

        return $helper;
    }
}

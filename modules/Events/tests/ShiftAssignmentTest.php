<?php

namespace Modules\Events\Tests;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Modules\Events\Actions\AssignHelper;
use Modules\Events\Actions\AssignShifts;
use Modules\Events\Actions\RegisterHelper;
use Modules\Events\Actions\SaveAvailability;
use Modules\Events\Actions\SavePreferences;
use Modules\Events\Enums\AssignmentSource;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;
use Modules\Events\Notifications\HelperShiftsNotification;
use Modules\Events\Support\HelperLink;
use Tests\TestCase;

/**
 * Mode "Einteilen": draw, assign by hand with the warning (F9), take out, publish with mail 2 and
 * calendar file, withdraw, the late signup (F19) and the own shifts on the personal page (F8).
 */
class ShiftAssignmentTest extends TestCase
{
    private Event $event;

    private ShiftPlan $plan;

    private ShiftPlanDay $day;

    private Shift $bar;

    private Shift $desk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activateModule('events');
        $this->event = Event::forceCreate(['name' => 'Sommerfest', 'starts_at' => '2027-06-25 10:00', 'ends_at' => '2027-06-26 02:00']);
        $this->plan = ShiftPlan::forceCreate(['event_id' => $this->event->id, 'slot_minutes' => 30, 'link_enabled' => true]);
        $this->day = $this->plan->days()->create(['date' => '2027-06-25', 'starts_minute' => 600, 'ends_minute' => 1560]);
        $this->bar = $this->shift('Bierausschank', 720, 810, 1, 1);
        $this->desk = $this->shift('Kasse', 780, 900);
    }

    private function shift(string $name, int $from, int $to, int $capacity = 1, int $optional = 0): Shift
    {
        return Shift::forceCreate(['shift_plan_id' => $this->plan->id, 'shift_plan_day_id' => $this->day->id, 'name' => $name,
            'starts_minute' => $from, 'ends_minute' => $to, 'capacity' => $capacity, 'optional_capacity' => $optional, 'place' => 'Wiese']);
    }

    /**
     * A helper with time from 11:00 to 16:00 and wishes per shift.
     *
     * @param  array<int, int>  $levels
     */
    private function helper(string $name, array $levels = [], ?string $email = null): ShiftHelper
    {
        $helper = app(RegisterHelper::class)->handle($this->plan, ['name' => $name, 'email' => $email ?? mb_strtolower(explode(' ', $name)[0]).'@example.org', 'department' => 'FB 4 Gestaltung']);
        app(SaveAvailability::class)->handle($helper, [['day' => $this->day->id, 'start' => 660, 'end' => 960]], null, null);
        app(SavePreferences::class)->handle($helper->refresh(), $levels);

        return $helper->refresh();
    }

    private function manager(): User
    {
        return $this->userWithPermissions('events.view', 'events.shifts.manage');
    }

    private function url(string $path): string
    {
        return "/events/{$this->event->id}/plan{$path}";
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function draw(array $options = []): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url('/draw'), ['replace_auto' => true, 'only_complete' => true, 'max_shifts_per_day' => 3, 'seed' => 5, ...$options]);
    }

    public function test_only_who_may_change_the_plan_assigns(): void
    {
        $this->helper('Lea Schmitz');

        $this->actingAs($this->userWithPermissions('events.view'))->getJson($this->url('/assignments'))->assertForbidden();
        $this->actingAs($this->userWithPermissions('events.view'))->postJson($this->url('/draw'), ['replace_auto' => true, 'only_complete' => true, 'max_shifts_per_day' => 3])->assertForbidden();
        $this->actingAs($this->manager())->getJson($this->url('/assignments'))->assertOk()
            ->assertJsonPath('helpers', 1)->assertJsonPath('places', 2)->assertJsonPath('missing', 2);
    }

    public function test_the_draw_fills_places_keeps_manual_ones_and_reports_open_places(): void
    {
        $lea = $this->helper('Lea Schmitz', [$this->desk->id => -1]);
        $tom = $this->helper('Tom Becker');

        $this->draw()->assertOk()
            ->assertJsonPath('missing', 0)
            ->assertJsonPath('seed', 5)
            ->assertJsonPath('message', 'Ausgelost: 2 von 2 Plätzen besetzt. Von Hand Eingeteilte sind geblieben.');
        // Lea refuses the cash desk, so she is at the bar and Tom at the desk
        $this->assertSame($lea->id, ShiftAssignment::where('shift_id', $this->bar->id)->value('shift_helper_id'));
        $this->assertSame($tom->id, ShiftAssignment::where('shift_id', $this->desk->id)->value('shift_helper_id'));
        $this->assertSame(AssignmentSource::Auto, ShiftAssignment::first()->source);

        // a manual assignment survives drawing again
        ShiftAssignment::query()->delete();
        app(AssignHelper::class)->handle($this->bar, $tom->refresh(), $this->manager(), true);
        // Lea refuses the desk and Tom is busy: the desk stays open, with the reason
        $this->draw(['seed' => 9])->assertOk()
            ->assertJsonPath('open.0.shift_id', $this->desk->id)
            ->assertJsonPath('open.0.reason', '1 mit Zeit will nicht · 1 mit Zeit ist zur selben Zeit eingeteilt');
        $this->assertTrue(ShiftAssignment::where('shift_id', $this->bar->id)->where('shift_helper_id', $tom->id)->where('source', AssignmentSource::Manual)->exists());
    }

    public function test_assigning_by_hand_warns_for_will_gar_nicht_and_refuses_overlaps(): void
    {
        $lea = $this->helper('Lea Schmitz', [$this->bar->id => -1]);
        $manager = $this->manager();

        $candidates = $this->actingAs($manager)->getJson($this->url("/shifts/{$this->bar->id}/candidates"))->assertOk()->json();
        $this->assertSame('avoid', $candidates[0]['key']);
        $this->assertTrue($candidates[0]['options'][0]['warn']);

        $this->actingAs($manager)->postJson($this->url("/shifts/{$this->bar->id}/assignments"), ['helper_id' => $lea->id])
            ->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->assertSame(0, ShiftAssignment::count());

        $this->actingAs($manager)->postJson($this->url("/shifts/{$this->bar->id}/assignments"), ['helper_id' => $lea->id, 'confirm' => true])
            ->assertOk()->assertJsonPath("shifts.{$this->bar->id}.assigned.0.flag", 'avoid')->assertJsonPath("shifts.{$this->bar->id}.assigned.0.manual", true);

        // the cash desk overlaps the bar: never, not even with confirm
        $this->actingAs($manager)->postJson($this->url("/shifts/{$this->desk->id}/assignments"), ['helper_id' => $lea->id, 'confirm' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('message');
        $busy = collect($this->actingAs($manager)->getJson($this->url("/shifts/{$this->desk->id}/candidates"))->json())->firstWhere('key', 'busy');
        $this->assertTrue($busy['options'][0]['disabled']);

        // take out again
        $assignment = ShiftAssignment::sole();
        $this->actingAs($manager)->deleteJson($this->url("/assignments/{$assignment->id}"))->assertOk()->assertJsonPath('assignments', 0);
    }

    public function test_a_shift_of_another_plan_is_not_found(): void
    {
        $other = Event::forceCreate(['name' => 'Grillfest', 'starts_at' => '2027-07-25 10:00', 'ends_at' => '2027-07-25 20:00']);
        ShiftPlan::forceCreate(['event_id' => $other->id, 'slot_minutes' => 30]);
        $lea = $this->helper('Lea Schmitz');

        $this->actingAs($this->manager())->postJson("/events/{$other->id}/plan/shifts/{$this->bar->id}/assignments", ['helper_id' => $lea->id])->assertNotFound();
    }

    public function test_publishing_sends_mail_2_once_with_a_calendar_file_and_blocks_drawing(): void
    {
        Notification::fake();
        app(Settings::class)->set(['mail.host' => 'smtp.example.org']);
        $lea = $this->helper('Lea Schmitz', [$this->desk->id => -1]);
        $this->helper('Tom Becker', [], '');
        $this->draw()->assertOk();

        $this->actingAs($this->manager())->putJson($this->url('/publish'))->assertOk()
            ->assertJsonPath('message', 'Veröffentlicht. 1 Mail ist unterwegs.');
        Notification::assertSentOnDemandTimes(HelperShiftsNotification::class, 1);
        Notification::assertSentOnDemand(HelperShiftsNotification::class, function (HelperShiftsNotification $notification, array $channels, object $notifiable) {
            return $notifiable->routes['mail'] === 'lea@example.org';
        });
        $this->assertNotNull($lea->refresh()->published_mail_at);

        // drawing is blocked; publishing again sends nothing new
        $this->draw()->assertUnprocessable();
        $this->actingAs($this->manager())->putJson($this->url('/publish'))->assertOk()->assertJsonPath('message', 'Veröffentlicht.');
        Notification::assertSentOnDemandTimes(HelperShiftsNotification::class, 1);

        // the calendar file of the helper
        $ics = $this->get(HelperLink::url($lea, 'kalender.ics'))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString("UID:shift-{$this->bar->id}-helper-{$lea->id}@", $ics);
        $this->assertStringContainsString('DTSTART:20270625T100000Z', $ics);
        $this->assertStringNotContainsString('lea@example.org', $ics);

        // withdrawn: the calendar is gone, drawing works again
        $this->actingAs($this->manager())->deleteJson($this->url('/publish'))->assertOk()->assertJsonPath('published_at', null);
        $this->get(HelperLink::url($lea, 'kalender.ics'))->assertNotFound();
        $this->draw()->assertOk();
    }

    public function test_publishing_needs_an_assignment(): void
    {
        $this->helper('Lea Schmitz');

        $this->actingAs($this->manager())->putJson($this->url('/publish'))->assertUnprocessable()->assertJsonValidationErrors('message');
    }

    public function test_a_late_signup_is_assigned_when_it_fits(): void
    {
        Notification::fake();
        app(Settings::class)->set(['mail.host' => 'smtp.example.org']);
        $this->helper('Lea Schmitz', [$this->desk->id => -1]);
        $this->plan->update(['assigned_at' => now()]);
        app(AssignShifts::class)->handle($this->plan, ['replace_auto' => true, 'only_complete' => true, 'max_shifts_per_day' => 3, 'seed' => 3]);
        $this->actingAs($this->manager())->putJson($this->url('/publish'))->assertOk();

        // Tom comes later and takes the open cash desk; he gets mail 2 right away
        $tom = $this->helper('Tom Becker');
        $this->assertTrue(ShiftAssignment::where('shift_id', $this->desk->id)->where('shift_helper_id', $tom->id)->exists());
        Notification::assertSentOnDemand(HelperShiftsNotification::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'tom@example.org');

        // Mara refuses everything left: she shows up under "Zu prüfen"
        $mara = $this->helper('Mara Peters', [$this->bar->id => -1, $this->desk->id => -1]);
        $this->assertSame(0, $mara->assignments()->count());
        $problems = collect($this->actingAs($this->manager())->getJson($this->url('/assignments'))->json('problems'));
        $this->assertTrue($problems->contains(fn (array $problem) => $problem['kind'] === 'late' && str_contains($problem['text'], 'Mara Peters')));
    }

    public function test_changes_after_the_draw_are_marked(): void
    {
        $lea = $this->helper('Lea Schmitz');
        $this->draw()->assertOk();
        $this->assertFalse($lea->refresh()->changed_after_assignment);

        app(SaveAvailability::class)->handle($lea, [['day' => $this->day->id, 'start' => 600, 'end' => 960]], null, null);

        $this->assertTrue($lea->refresh()->changed_after_assignment);
        $this->actingAs($this->manager())->getJson($this->url('/assignments'))->assertJsonPath('problems.0.kind', 'changed');
    }

    public function test_the_personal_page_shows_the_own_shifts_and_mates_only_when_published(): void
    {
        $lea = $this->helper('Lea Schmitz', [$this->desk->id => -1]);
        $tom = $this->helper('Tom Becker', [$this->desk->id => -1]);
        $this->draw()->assertOk();

        $this->get(HelperLink::url($lea))->assertInertia(fn (AssertableInertia $page) => $page->where('helper.published', false)->where('helper.shifts', []));

        $this->actingAs($this->manager())->putJson($this->url('/publish'))->assertOk();
        auth()->logout();
        $this->get(HelperLink::url($lea))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('helper.published', true)
            ->where('helper.shifts.0.name', 'Bierausschank')
            ->where('helper.shifts.0.mates', ['Tom B.'])
            ->where('helper.calendar', HelperLink::url($lea, 'kalender.ics')));
        // one of the two is reinforcement
        $this->assertSame(1, collect([$lea, $tom])->filter(fn (ShiftHelper $helper) => $this->get(HelperLink::url($helper))->viewData('page')['props']['helper']['shifts'][0]['reinforcement'])->count());

        // without "Mitschichtler zeigen" no names
        $this->plan->forceFill(['show_names' => false])->save();
        $this->get(HelperLink::url($lea))->assertInertia(fn (AssertableInertia $page) => $page->where('helper.shifts.0.mates', []));
    }
}

<?php

namespace Modules\Events\Tests;

use App\Models\User;
use Modules\Events\Actions\CreateShiftSeries;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;
use Modules\Events\Support\ShiftPlanData;
use Modules\Events\Support\ShiftPlanPrint;
use Tests\TestCase;

/**
 * Shift plan of an event: days with windows, shifts in wall clock minutes, moving, series, columns,
 * the pdf, who may change it.
 */
class ShiftPlanTest extends TestCase
{
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->activateModule('events');
        $this->event = Event::forceCreate(['name' => 'Sommerfest', 'starts_at' => '2027-06-25 10:00', 'ends_at' => '2027-06-27 02:00']);
    }

    private function manager(): User
    {
        return $this->userWithPermissions('events.view', 'events.shifts.manage');
    }

    /**
     * @return array<string, mixed>
     */
    private function planData(array $overrides = []): array
    {
        return [
            'slot_minutes' => 45,
            'days' => [
                ['date' => '2027-06-25', 'starts_minute' => 600, 'ends_minute' => 1560],
                ['date' => '2027-06-26', 'starts_minute' => 600, 'ends_minute' => 1440],
            ],
            ...$overrides,
        ];
    }

    private function plan(): ShiftPlan
    {
        $this->actingAs($this->manager())->putJson("/events/{$this->event->id}/plan", $this->planData())->assertOk();

        return ShiftPlan::firstOrFail();
    }

    private function day(ShiftPlan $plan, int $index = 0): ShiftPlanDay
    {
        return $plan->days()->get()[$index];
    }

    /**
     * @return array<string, mixed>
     */
    private function shiftData(ShiftPlanDay $day, array $overrides = []): array
    {
        return ['name' => 'Bierausschank', 'shift_plan_day_id' => $day->id, 'starts_minute' => 600, 'ends_minute' => 810, 'capacity' => 2, 'optional_capacity' => 1, 'place' => 'Zelt', ...$overrides];
    }

    public function test_a_plan_is_created_with_chosen_days_and_windows(): void
    {
        $plan = $this->plan();

        $this->assertSame(45, $plan->slot_minutes);
        $this->assertSame(['2027-06-25', '2027-06-26'], $plan->days->map(fn ($day) => $day->date->format('Y-m-d'))->all());
        $this->assertSame(1560, $this->day($plan)->ends_minute);
        $this->actingAs($this->userWithPermissions('events.view'))->getJson("/events/{$this->event->id}/plan/data")
            ->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('plan.days.0.label', 'Fr 25.06.')->assertJsonCount(3, 'event_days');
    }

    public function test_days_and_windows_are_checked(): void
    {
        $user = $this->manager();
        $url = "/events/{$this->event->id}/plan";

        $this->actingAs($user)->putJson($url, $this->planData(['days' => [['date' => '2027-06-28', 'starts_minute' => 600, 'ends_minute' => 900]]]))->assertJsonValidationErrors('days.0.date');
        $this->actingAs($user)->putJson($url, $this->planData(['days' => [['date' => '2027-06-25', 'starts_minute' => 602, 'ends_minute' => 900]]]))->assertJsonValidationErrors('days.0.starts_minute');
        // the first day ends at 02:00, the second must not start before
        $this->actingAs($user)->putJson($url, $this->planData(['days' => [
            ['date' => '2027-06-25', 'starts_minute' => 600, 'ends_minute' => 1560],
            ['date' => '2027-06-26', 'starts_minute' => 60, 'ends_minute' => 600],
        ]]))->assertJsonValidationErrors('days.0.starts_minute');
        $this->actingAs($user)->putJson($url, $this->planData(['slot_minutes' => 7]))->assertJsonValidationErrors('slot_minutes');
        $this->assertSame(0, ShiftPlan::count());
    }

    public function test_a_shift_may_end_inside_a_slot_but_not_outside_the_window(): void
    {
        $plan = $this->plan();
        $user = $this->manager();
        $url = "/events/{$this->event->id}/plan/shifts";

        // 10:00 to 13:30 with a grid of 45 minutes
        $this->actingAs($user)->postJson($url, $this->shiftData($this->day($plan)))->assertOk()
            ->assertJsonPath('plan.shifts.0.time', '10:00–13:30')->assertJsonPath('plan.columns', ['Bierausschank']);
        $this->actingAs($user)->postJson($url, $this->shiftData($this->day($plan), ['starts_minute' => 540]))->assertJsonValidationErrors('starts_minute');
        $this->actingAs($user)->postJson($url, $this->shiftData($this->day($plan), ['ends_minute' => 813]))->assertJsonValidationErrors('starts_minute');
        $this->actingAs($user)->postJson($url, $this->shiftData($this->day($plan), ['starts_minute' => 1380, 'ends_minute' => 1560]))->assertOk()
            ->assertJsonPath('plan.shifts.1.time', '23:00–02:00 (+1)');
        $this->actingAs($user)->postJson($url, $this->shiftData($this->day($plan), ['name' => '__floater']))->assertJsonValidationErrors('name');
    }

    public function test_floaters_have_no_place_and_no_column(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->manager())->postJson("/events/{$this->event->id}/plan/shifts", $this->shiftData($this->day($plan), ['name' => 'Springer', 'is_floater' => true, 'place' => 'Zelt']))->assertOk()
            ->assertJsonPath('plan.columns', [])->assertJsonPath('plan.shifts.0.place', null);
    }

    public function test_moving_counts_the_sequence_and_checks_the_new_day(): void
    {
        $plan = $this->plan();
        $shift = Shift::forceCreate([...$this->shiftData($this->day($plan)), 'shift_plan_id' => $plan->id]);
        $url = "/events/{$this->event->id}/plan/shifts/{$shift->id}/move";

        $this->actingAs($this->manager())->patchJson($url, ['starts_minute' => 690, 'ends_minute' => 900])->assertOk();
        $shift->refresh();
        $this->assertSame([690, 900, 1], [$shift->starts_minute, $shift->ends_minute, $shift->sequence]);
        $this->assertNotNull($shift->times_changed_at);

        // onto the second day: same time
        $this->actingAs($this->manager())->patchJson($url, ['starts_minute' => 690, 'ends_minute' => 900, 'shift_plan_day_id' => $this->day($plan, 1)->id])->assertOk();
        $this->assertSame($this->day($plan, 1)->id, $shift->refresh()->shift_plan_day_id);
        // the second day ends at midnight
        $this->actingAs($this->manager())->patchJson($url, ['starts_minute' => 1380, 'ends_minute' => 1500])->assertJsonValidationErrors('starts_minute');

        // a shift of another plan is not found
        $other = Event::forceCreate(['name' => 'Grillfest', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-01 20:00']);
        $this->actingAs($this->manager())->patchJson("/events/{$other->id}/plan/shifts/{$shift->id}/move", ['starts_minute' => 600, 'ends_minute' => 700])->assertNotFound();
    }

    public function test_the_night_the_clock_goes_forward_has_no_02_30(): void
    {
        $event = Event::forceCreate(['name' => 'Lange Nacht', 'starts_at' => '2027-03-27 20:00', 'ends_at' => '2027-03-28 06:00']);
        $user = $this->manager();
        $this->actingAs($user)->putJson("/events/{$event->id}/plan", ['slot_minutes' => 30, 'days' => [['date' => '2027-03-27', 'starts_minute' => 1200, 'ends_minute' => 1800]]])->assertOk();
        $day = $event->shiftPlan->days->first();

        $this->actingAs($user)->postJson("/events/{$event->id}/plan/shifts", $this->shiftData($day, ['starts_minute' => 1590, 'ends_minute' => 1680]))
            ->assertJsonValidationErrors('starts_minute');
        // 01:00 to 04:00 on the clock are two real hours
        $this->actingAs($user)->postJson("/events/{$event->id}/plan/shifts", $this->shiftData($day, ['starts_minute' => 1500, 'ends_minute' => 1680]))->assertOk();
        $this->assertSame(120, Shift::firstOrFail()->durationMinutes());
    }

    public function test_a_series_cuts_the_last_shift_or_leaves_it_out(): void
    {
        $this->assertSame([[600, 690, false], [690, 780, false], [780, 810, true]], array_map(fn ($block) => array_values($block), CreateShiftSeries::blocks(600, 810, 90, false)));
        $this->assertCount(2, CreateShiftSeries::blocks(600, 810, 90, true));

        $plan = $this->plan();
        $this->actingAs($this->manager())->postJson("/events/{$this->event->id}/plan/series", [
            'name' => 'Kasse', 'capacity' => 1, 'day_ids' => [$this->day($plan)->id, $this->day($plan, 1)->id], 'starts_minute' => 600, 'ends_minute' => 810, 'length' => 90,
        ])->assertOk()->assertJsonPath('message', '6 Schichten angelegt.');
        $this->assertSame(6, Shift::where('name', 'Kasse')->count());
    }

    public function test_removing_a_day_with_shifts_asks_first_and_a_window_does_not_cut_shifts(): void
    {
        $plan = $this->plan();
        Shift::forceCreate([...$this->shiftData($this->day($plan, 1)), 'shift_plan_id' => $plan->id]);
        $user = $this->manager();
        $url = "/events/{$this->event->id}/plan";
        $first = $this->planData()['days'][0];

        $this->actingAs($user)->putJson($url, $this->planData(['days' => [$first]]))->assertJsonValidationErrors('confirm_delete');
        $this->actingAs($user)->putJson($url, $this->planData(['days' => [$first, ['date' => '2027-06-26', 'starts_minute' => 720, 'ends_minute' => 1440]]]))
            ->assertJsonValidationErrors('days');
        $this->actingAs($user)->putJson($url, $this->planData(['days' => [$first], 'confirm_delete' => true]))->assertOk();
        $this->assertSame(0, Shift::count());
        $this->assertSame(1, $plan->days()->count());
    }

    public function test_columns_are_renamed_and_ordered(): void
    {
        $plan = $this->plan();
        foreach (['Aufbau', 'Kasse', 'Bierausschank'] as $name) {
            Shift::forceCreate([...$this->shiftData($this->day($plan)), 'name' => $name, 'shift_plan_id' => $plan->id]);
        }
        $url = "/events/{$this->event->id}/plan/columns";

        $this->assertSame(['Aufbau', 'Bierausschank', 'Kasse'], $plan->columns());
        $this->actingAs($this->manager())->putJson($url, ['order' => ['Kasse', 'Aufbau']])->assertOk()->assertJsonPath('plan.columns', ['Kasse', 'Aufbau', 'Bierausschank']);
        $this->actingAs($this->manager())->putJson($url, ['from' => 'Kasse', 'to' => 'Eintritt'])->assertOk()->assertJsonPath('plan.columns', ['Eintritt', 'Aufbau', 'Bierausschank']);
    }

    public function test_like_last_time_copies_the_shifts_of_an_earlier_plan(): void
    {
        $plan = $this->plan();
        Shift::forceCreate([...$this->shiftData($this->day($plan)), 'shift_plan_id' => $plan->id]);
        Shift::forceCreate([...$this->shiftData($this->day($plan)), 'name' => 'Nacht', 'starts_minute' => 1380, 'ends_minute' => 1500, 'shift_plan_id' => $plan->id]);
        $next = Event::forceCreate(['name' => 'Sommerfest 2028', 'starts_at' => '2028-06-23 10:00', 'ends_at' => '2028-06-23 23:00']);
        $user = $this->manager();

        $this->actingAs($user)->getJson("/events/{$next->id}/plan/data")->assertJsonPath('earlier_plans.0.value', $plan->id);
        $this->actingAs($user)->putJson("/events/{$next->id}/plan", ['slot_minutes' => 30, 'copy_from' => $plan->id, 'days' => [['date' => '2028-06-23', 'starts_minute' => 600, 'ends_minute' => 1440]]])
            ->assertOk()->assertJsonPath('plan.shifts.0.name', 'Bierausschank')->assertJsonPath('message', '1 Schicht des alten Plans passte nicht in die Zeitfenster.');
    }

    public function test_like_last_time_suggests_the_same_event_first_and_searches_all(): void
    {
        $same = $this->plan();
        Shift::forceCreate([...$this->shiftData($this->day($same)), 'shift_plan_id' => $same->id]);
        foreach (range(1, ShiftPlanData::SUGGESTIONS + 2) as $number) {
            $event = Event::forceCreate(['name' => "Grillfest {$number}", 'starts_at' => sprintf('2028-01-%02d 10:00', $number), 'ends_at' => sprintf('2028-01-%02d 20:00', $number)]);
            $plan = ShiftPlan::forceCreate(['event_id' => $event->id, 'slot_minutes' => 30]);
            $day = ShiftPlanDay::forceCreate(['shift_plan_id' => $plan->id, 'date' => $event->starts_at->toDateString(), 'starts_minute' => 600, 'ends_minute' => 1200]);
            Shift::forceCreate([...$this->shiftData($day), 'shift_plan_id' => $plan->id]);
        }
        // a plan without shifts is never offered
        $empty = Event::forceCreate(['name' => 'Grillfest leer', 'starts_at' => '2029-01-01 10:00', 'ends_at' => '2029-01-01 20:00']);
        ShiftPlan::forceCreate(['event_id' => $empty->id, 'slot_minutes' => 30]);
        $next = Event::forceCreate(['name' => 'sommerfest', 'starts_at' => '2029-06-23 10:00', 'ends_at' => '2029-06-23 23:00']);
        $user = $this->manager();

        $suggestions = $this->actingAs($user)->getJson("/events/{$next->id}/plan/data")->assertOk()->json('earlier_plans');
        $this->assertCount(ShiftPlanData::SUGGESTIONS, $suggestions);
        $this->assertSame($same->id, $suggestions[0]['value']);
        $this->assertStringStartsWith('Grillfest 10 ', $suggestions[1]['label']);

        $found = $this->actingAs($user)->getJson("/events/{$next->id}/plan/earlier?q=grillfest 1")->assertOk()->json();
        $this->assertSame(['Grillfest 10', 'Grillfest 1'], array_map(fn (array $option) => explode(' (', $option['label'])[0], $found));
        $this->actingAs($user)->getJson("/events/{$next->id}/plan/earlier?q=%25")->assertOk()->assertExactJson([]);
        $this->actingAs($this->userWithPermissions('events.view'))->getJson("/events/{$next->id}/plan/earlier?q=grill")->assertForbidden();
    }

    public function test_only_the_permission_or_the_own_team_changes_the_plan(): void
    {
        $url = "/events/{$this->event->id}/plan";
        $this->actingAs($this->userWithPermissions('events.view', 'events.manage'))->putJson($url, $this->planData())->assertForbidden();
        $this->actingAs($this->userWithPermissions('events.view', 'events.create'))->putJson($url, $this->planData())->assertForbidden();

        $organizer = $this->userWithPermissions('events.view', 'events.create');
        $this->event->organizers()->attach($organizer);
        $this->actingAs($organizer)->putJson($url, $this->planData())->assertOk()->assertJsonPath('can_manage', true);
        $this->actingAs($this->userWithPermissions('events.view'))->get("{$url}/pdf")->assertForbidden();
    }

    public function test_the_pdf_fits_a_day_on_one_page_high_and_splits_columns_evenly(): void
    {
        $plan = $this->plan();
        $day = $this->day($plan);
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $name) {
            Shift::forceCreate([...$this->shiftData($day), 'name' => $name, 'starts_minute' => 600, 'ends_minute' => 1560, 'shift_plan_id' => $plan->id]);
        }
        $overlapping = Shift::forceCreate([...$this->shiftData($day), 'name' => 'A', 'starts_minute' => 660, 'ends_minute' => 720, 'shift_plan_id' => $plan->id]);

        $pages = app(ShiftPlanPrint::class)->pages($plan->fresh());

        // first day: 7 columns are two pages of 4 and 3, the second day has no shifts
        $this->assertCount(3, $pages);
        $this->assertSame([2, 2, 1], array_column($pages, 'parts'));
        $this->assertSame([4, 3, 0], array_map(fn (array $page) => count($page['columns']), $pages));
        $this->assertSame($pages[0]['columnWidth'], $pages[1]['columnWidth']);
        $blocks = collect($pages[0]['columns'][0]['blocks']);
        $this->assertLessThanOrEqual(ShiftPlanPrint::GRID_HEIGHT, $blocks->max(fn (array $block) => $block['top'] + $block['height']));
        // two shifts of one column that overlap share its width
        $this->assertEqualsWithDelta($pages[0]['columnWidth'] / 2 - 0.8, $blocks->firstWhere('shift.id', $overlapping->id)['width'], 0.01);
    }

    public function test_the_plan_as_pdf_and_the_tab(): void
    {
        $plan = $this->plan();
        Shift::forceCreate([...$this->shiftData($this->day($plan)), 'shift_plan_id' => $plan->id]);

        $this->actingAs($this->manager())->get("/events/{$this->event->id}/plan/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->manager())->get("/events/{$this->event->id}/schichtplan")->assertOk()
            ->assertInertia(fn ($page) => $page->where('tab', 'schichtplan')->where('tabs.0.component', 'Events::ShiftsTab'));
    }

    public function test_deleting_the_event_deletes_its_plan(): void
    {
        $plan = $this->plan();
        Shift::forceCreate([...$this->shiftData($this->day($plan)), 'shift_plan_id' => $plan->id]);

        $this->actingAs($this->userWithPermissions('events.view', 'events.manage'))->delete("/events/{$this->event->id}")->assertRedirect();
        $this->assertSame(0, ShiftPlan::count() + Shift::count());
    }
}

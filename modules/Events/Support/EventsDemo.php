<?php

namespace Modules\Events\Support;

use App\Models\User;
use App\Support\Demo\DemoContext;
use App\Support\Demo\DemoPart;
use Modules\Events\Actions\CreateShiftSeries;
use Modules\Events\Actions\SaveShift;
use Modules\Events\Actions\SaveShiftPlan;
use Modules\Events\Models\Event;
use Modules\Events\Models\ShiftPlanDay;

/**
 * Demo data of the event module: 12 events from two months ago to two months ahead, with a
 * responsible member and an organizing team; three of them have a shift plan built from the
 * blocks below (set-up, a bar in shifts that end inside a slot, cash desk, floaters, clean-up). Runs before the loan module (order 45 against 50),
 * which finds them under the tag "event" and hangs its loans on them.
 */
class EventsDemo implements DemoPart
{
    /**
     * Names of the events, in the order of time.
     *
     * @var list<string>
     */
    public const EVENTS_WITH_PLAN = ['Erstiwoche', 'Sommerfest', 'Grillfest'];

    /**
     * Shifts of every day of a plan, as series: minutes after the start of the window ("from"),
     * minutes before its end ("to"), length of one shift, people and reinforcement.
     *
     * @var list<array{name: string, place: string|null, from: int, to: int, length: int, capacity: list<int>, optional: list<int>, floater?: bool}>
     */
    private const SERIES = [
        ['name' => 'Bierausschank', 'place' => 'Zelt am Eingang', 'from' => 60, 'to' => 60, 'length' => 90, 'capacity' => [2, 3], 'optional' => [0, 1]],
        ['name' => 'Kasse', 'place' => 'Eingang', 'from' => 60, 'to' => 60, 'length' => 120, 'capacity' => [1], 'optional' => [0]],
        ['name' => 'Grill', 'place' => 'Wiese', 'from' => 90, 'to' => 120, 'length' => 105, 'capacity' => [2], 'optional' => [0, 1, 2]],
        ['name' => 'Springer', 'place' => null, 'from' => 60, 'to' => 60, 'length' => 180, 'capacity' => [1, 2], 'optional' => [0], 'floater' => true],
    ];

    public function __construct(
        private readonly SaveShiftPlan $savePlan,
        private readonly SaveShift $saveShift,
        private readonly CreateShiftSeries $series,
    ) {}

    /**
     * @var list<string>
     */
    public const EVENTS = ['Erstiwoche', 'Sommerfest', 'Weihnachtsfeier', 'Spieleabend', 'Grillfest', 'Hörsaalkino', 'Fachschaftsfahrt', 'Absolventenfeier', 'Tag der offenen Tür', 'Lange Nacht der Wissenschaft', 'Kneipentour', 'Filmabend'];

    /**
     * {@inheritDoc}
     */
    public function run(DemoContext $demo): void
    {
        $members = User::where('is_disabled', false)->orderBy('id')->get()->all();

        foreach (self::EVENTS as $index => $name) {
            $start = $demo->today->addDays(-60 + $index * 11)->setTime(16, 0);
            $responsible = $demo->pick($members);
            $event = new Event([
                'name' => $name,
                'starts_at' => $start,
                'ends_at' => $start->addHours($demo->pick([6, 10, 30])),
                'place' => $demo->pick(['Foyer', 'Wiese hinter Gebäude W', 'Mensa', 'Hörsaal 1', 'Kellerbar']),
                'responsible_user_id' => $responsible->id,
            ]);
            $event->created_by = $demo->actor->id;
            $event->save();
            // an organizing team of up to three besides the responsible member
            $team = array_filter($demo->shuffle($members), fn (User $member) => $member->id !== $responsible->id);
            $event->organizers()->sync(array_map(fn (User $member) => $member->id, array_slice($team, 0, $demo->int(0, 3))));
            $demo->tag('event', $event);
            if (in_array($name, self::EVENTS_WITH_PLAN, true)) {
                $this->createPlan($demo, $event);
            }
        }
    }

    /**
     * A plan over all days of the event: from 15:00 (10:00 on later days) until the end of the
     * event, at most 02:00 of the next day; set-up on the first day, clean-up on the last.
     */
    private function createPlan(DemoContext $demo, Event $event): void
    {
        $days = [];
        $end = (int) $event->starts_at->copy()->startOfDay()->diffInMinutes($event->ends_at);
        for ($offset = 0; $offset * 1440 < $end; $offset++) {
            $date = $event->starts_at->copy()->startOfDay()->addDays($offset);
            $days[] = [
                'date' => $date->format('Y-m-d'),
                'starts_minute' => $offset === 0 ? 900 : 600,
                'ends_minute' => min($end - $offset * 1440, 1560),
            ];
        }
        $days = array_values(array_filter($days, fn (array $day) => $day['ends_minute'] - $day['starts_minute'] >= 240));
        if ($days === []) {
            return;
        }
        $plan = $this->savePlan->handle($event, ['slot_minutes' => $demo->pick([30, 45]), 'days' => $days])['plan'];
        $planDays = $plan->days()->get();

        foreach ($planDays as $day) {
            /** @var ShiftPlanDay $day */
            foreach (self::SERIES as $block) {
                $this->series->handle($plan, [
                    'name' => $block['name'],
                    'place' => $block['place'],
                    'is_floater' => $block['floater'] ?? false,
                    'capacity' => $demo->pick($block['capacity']),
                    'optional_capacity' => $demo->pick($block['optional']),
                    'day_ids' => [$day->id],
                    'starts_minute' => $day->starts_minute + $block['from'],
                    'ends_minute' => $day->ends_minute - $block['to'],
                    'length' => $block['length'],
                ]);
            }
        }
        $first = $planDays->first();
        $last = $planDays->last();
        $this->saveShift->handle($plan, null, ['name' => 'Aufbau', 'place' => $event->place, 'shift_plan_day_id' => $first->id,
            'starts_minute' => $first->starts_minute, 'ends_minute' => $first->starts_minute + 90, 'capacity' => 4, 'optional_capacity' => 2]);
        $this->saveShift->handle($plan, null, ['name' => 'Abbau', 'place' => $event->place, 'shift_plan_day_id' => $last->id,
            'starts_minute' => $last->ends_minute - 90, 'ends_minute' => $last->ends_minute, 'capacity' => 4, 'optional_capacity' => 0]);
        $plan->update(['column_order' => ['Aufbau', 'Bierausschank', 'Grill', 'Kasse', 'Abbau']]);
    }
}

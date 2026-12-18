<?php

namespace Modules\Events\Support;

use App\Models\User;
use App\Support\Demo\DemoContext;
use App\Support\Demo\DemoPart;
use Modules\Events\Actions\AssignShifts;
use Modules\Events\Actions\CreateShiftSeries;
use Modules\Events\Actions\RegisterHelper;
use Modules\Events\Actions\SaveAvailability;
use Modules\Events\Actions\SavePreferences;
use Modules\Events\Actions\SaveShift;
use Modules\Events\Actions\SaveShiftPlan;
use Modules\Events\EventsServiceProvider;
use Modules\Events\Models\Event;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;

/**
 * Demo data of the event module: 12 events from two months ago to two months ahead, with a
 * responsible member and an organizing team; three of them have a shift plan built from the
 * blocks below (set-up, a bar in shifts that end inside a slot, cash desk, floaters, clean-up), and the
 * plan of the "Tag der offenen Tür" has an open signup link with helpers, drawn but not published. Runs before the loan module (order 45 against 50),
 * which finds them under the tag "event" and hangs its loans on them.
 */
class EventsDemo implements DemoPart
{
    /**
     * Names of the events, in the order of time.
     *
     * @var list<string>
     */
    public const EVENTS_WITH_PLAN = ['Erstiwoche', 'Sommerfest', 'Grillfest', 'Tag der offenen Tür'];

    /**
     * Event in the future whose signup link is open, with helpers in every state.
     *
     * @var string
     */
    public const EVENT_WITH_SIGNUP = 'Tag der offenen Tür';

    /**
     * @var list<string>
     */
    private const FIRST_NAMES = ['Lea', 'Tom', 'Sara', 'Jan', 'Nele', 'Finn', 'Lina', 'Max', 'Mara', 'Erik', 'Pia', 'Tim', 'Jule', 'Nils', 'Amira', 'Ole', 'Romy', 'Can'];

    /**
     * @var list<string>
     */
    private const LAST_NAMES = ['Schmitz', 'Becker', 'Hoffmann', 'Wagner', 'Keller', 'Yilmaz', 'Krüger', 'Jansen', 'Peters', 'Brandt', 'Vogel', 'Arslan'];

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
        private readonly RegisterHelper $register,
        private readonly SaveAvailability $saveAvailability,
        private readonly SavePreferences $savePreferences,
        private readonly AssignShifts $assign,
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
                $plan = $this->createPlan($demo, $event);
                if ($plan !== null && $name === self::EVENT_WITH_SIGNUP) {
                    $this->createHelpers($demo, $plan);
                    // drawn but not yet published: mode "Einteilen" with open places to fill
                    $this->assign->handle($plan, ['replace_auto' => true, 'only_complete' => true, 'max_shifts_per_day' => 3, 'seed' => $demo->int(1, 999999)]);
                }
            }
        }
    }

    /**
     * A plan over all days of the event: from 15:00 (10:00 on later days) until the end of the
     * event, at most 02:00 of the next day; set-up on the first day, clean-up on the last.
     */
    private function createPlan(DemoContext $demo, Event $event): ?ShiftPlan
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
            return null;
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

        return $plan;
    }

    /**
     * Signup link open with 18 helpers: eleven are done, five only gave their times (one of them
     * added by the organizers without an e-mail), two only their name. Free times are one to three blocks
     * per day, wishes 20 % "Will ich haben" and 10 % "Will gar nicht".
     */
    private function createHelpers(DemoContext $demo, ShiftPlan $plan): void
    {
        $plan->forceFill(['link_enabled' => true, 'intro' => 'Trag dich ein, wann du Zeit hast und welche Schichten du gern machst. Danke!'])->save();
        $days = $plan->days()->get();
        $shifts = $plan->shifts()->get();
        $departments = EventsServiceProvider::DEPARTMENTS;

        foreach (self::FIRST_NAMES as $index => $first) {
            $name = $first.' '.self::LAST_NAMES[$index % count(self::LAST_NAMES)];
            $byHand = $index === count(self::FIRST_NAMES) - 1;
            $helper = $this->register->handle($plan, [
                'name' => $name,
                'email' => $byHand ? null : mb_strtolower(str_replace(' ', '.', $name)).'@example.org',
                'department' => $demo->pick($departments),
            ], $byHand ? $demo->actor : null);

            // two only gave their name
            if ($index >= count(self::FIRST_NAMES) - 3 && ! $byHand) {
                continue;
            }
            $times = [];
            foreach ($days as $day) {
                $length = $day->ends_minute - $day->starts_minute;
                for ($block = $demo->int(1, 3); $block > 0; $block--) {
                    $start = $day->starts_minute + intdiv($demo->int(0, max(0, $length - 120)), 30) * 30;
                    $times[] = ['day' => $day->id, 'start' => $start, 'end' => min($day->ends_minute, $start + $demo->pick([120, 180, 240]))];
                }
            }
            $this->saveAvailability->handle($helper, $times, $demo->chance(0.2) ? $demo->int(1, 3) : null, $demo->chance(0.15) ? 'Kann erst ab 18 Uhr, wenn die Vorlesung länger geht.' : null);

            // the others from here on stop after their times
            if ($index >= count(self::FIRST_NAMES) - 7) {
                continue;
            }
            $levels = [];
            foreach ($shifts as $shift) {
                $levels[$shift->id] = (int) $demo->weighted(['1' => 20, '-1' => 10, '0' => 70]);
            }
            $this->savePreferences->handle($helper->refresh(), $levels);
        }
    }
}

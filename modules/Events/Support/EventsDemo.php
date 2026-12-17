<?php

namespace Modules\Events\Support;

use App\Models\User;
use App\Support\Demo\DemoContext;
use App\Support\Demo\DemoPart;
use Modules\Events\Models\Event;

/**
 * Demo data of the event module: 12 events from two months ago to two months ahead, with a
 * responsible member and an organizing team. Runs before the loan module (order 45 against 50),
 * which finds them under the tag "event" and hangs its loans on them.
 */
class EventsDemo implements DemoPart
{
    /**
     * Names of the events, in the order of time.
     *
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
        }
    }
}

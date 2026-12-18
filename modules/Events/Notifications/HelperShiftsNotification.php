<?php

namespace Modules\Events\Notifications;

use App\Notifications\StocksNotification;
use App\Support\Notifications\NotificationMessage;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Support\HelperLink;
use Modules\Events\Support\ShiftCalendar;

/**
 * Mail 2 to a helper (documentation/EVENTS.md#mails): the own shifts when the plan is published or
 * when a late signup is assigned (answer F19), with the shifts as calendar file. Goes once per
 * person (shift_helpers.published_mail_at); later changes send nothing (answer F22).
 */
class HelperShiftsNotification extends StocksNotification
{
    /**
     * A helper deleted before the mail left needs no mail.
     *
     * @var bool
     */
    public $deleteWhenMissingModels = true;

    public function __construct(public ShiftHelper $helper) {}

    public function event(): string
    {
        return 'events.helper_shifts';
    }

    public function message(object $notifiable): NotificationMessage
    {
        $helper = $this->helper->loadMissing(['plan.event', 'assignments.shift.day']);
        $event = $helper->plan->event;
        $shifts = $helper->assignments->map->shift->sortBy(fn ($shift) => $shift->startsAt())->values();
        $lines = $shifts->map(fn ($shift) => $shift->day->label().' '.$shift->timeLabel().': '.$shift->name
            .($shift->is_floater ? ' (Springer)' : ($shift->place ? ', '.$shift->place : '')))->all();

        return (new NotificationMessage(
            title: "Deine Schichten für {$event->name}",
            lines: [
                "der Schichtplan für {$event->name} steht. Du bist ".($shifts->count() === 1 ? 'in dieser Schicht' : "in diesen {$shifts->count()} Schichten").' eingeteilt:',
                ...$lines,
                'Im Anhang sind die Schichten für deinen Kalender. Änderungen siehst du immer über den Knopf; per Mail kommt dazu nichts mehr.',
            ],
            url: HelperLink::url($helper),
            action: 'Meine Schichten',
        ))->attach('schichten.ics', fn () => app(ShiftCalendar::class)->ics($helper));
    }
}

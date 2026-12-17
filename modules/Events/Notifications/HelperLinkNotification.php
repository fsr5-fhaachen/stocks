<?php

namespace Modules\Events\Notifications;

use App\Notifications\StocksNotification;
use App\Support\Notifications\NotificationMessage;
use App\Support\Settings;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Support\HelperLink;

/**
 * Mail 1 to a helper (documentation/EVENTS.md#mails): the personal link after the signup, or again
 * when the organizers send it ("Link per Mail schicken"). Goes to the address of the helper only,
 * never names the entered name (somebody may have typed a foreign address).
 */
class HelperLinkNotification extends StocksNotification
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
        return 'events.helper_link';
    }

    public function message(object $notifiable): NotificationMessage
    {
        $settings = app(Settings::class);
        $event = $this->helper->plan->event;
        $days = (int) $settings->get('events.helper_retention_days', 90);

        return new NotificationMessage(
            title: "Dein Link für {$event->name}",
            lines: [
                "danke, dass du bei {$event->name} ({$event->starts_at->format('d.m.Y')} bis {$event->ends_at->format('d.m.Y')}) hilfst.",
                'Mit dem Knopf kommst du zu deinen Angaben: dort trägst du ein oder änderst, wann du Zeit hast und welche Schichten du gern machst. Sobald die Orga den Plan veröffentlicht, siehst du dort deine Schichten.',
                "Hast du dich nicht angemeldet, ignoriere diese Mail einfach. Die Angaben werden spätestens {$days} Tage nach der Veranstaltung gelöscht.",
            ],
            url: HelperLink::url($this->helper),
            action: 'Meine Angaben und Schichten',
        );
    }
}

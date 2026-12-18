<?php

namespace Modules\Catalog\Notifications;

use App\Notifications\StocksNotification;
use App\Support\Notifications\MailText;
use App\Support\Notifications\NotificationMessage;
use Modules\Catalog\Models\CatalogRequest;

/**
 * Mail to the guest when a request was declined, with the reason if there is one. Accepting needs
 * no mail of its own: the confirmation of the loan follows.
 */
class RequestDeclinedNotification extends StocksNotification
{
    public function __construct(public CatalogRequest $catalogRequest) {}

    public function event(): string
    {
        return 'catalog.request_declined';
    }

    public function message(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: "Deine Anfrage {$this->catalogRequest->number} wurde abgelehnt",
            lines: array_values(array_filter([
                'leider können wir deine Anfrage für '.$this->catalogRequest->pickup_at->format('d.m.Y H:i').' bis '.$this->catalogRequest->return_at->format('d.m.Y H:i').' nicht annehmen.',
                filled($this->catalogRequest->decline_reason) ? 'Grund: '.MailText::escape($this->catalogRequest->decline_reason) : null,
                'Du kannst gern eine neue Anfrage stellen, zum Beispiel für einen anderen Zeitraum. Der Link aus der ersten Mail zeigt den Stand weiterhin.',
            ])),
            greeting: 'Hallo '.MailText::escape($this->catalogRequest->name).',',
        );
    }
}

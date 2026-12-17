<?php

namespace Modules\Catalog\Notifications;

use App\Notifications\StocksNotification;
use App\Support\Notifications\MailText;
use App\Support\Notifications\NotificationMessage;
use App\Support\Settings;
use Modules\Catalog\Models\CatalogRequest;

/**
 * Mail to the guest after sending a request: the link that confirms the e-mail address. Only then
 * the members see the request. The same link shows its status later.
 */
class ConfirmRequestNotification extends StocksNotification
{
    public function __construct(public CatalogRequest $catalogRequest, public string $url) {}

    public function event(): string
    {
        return 'catalog.request_confirm';
    }

    public function message(object $notifiable): NotificationMessage
    {
        $organization = app(Settings::class)->get('organization.name');

        return new NotificationMessage(
            title: "Bitte bestätige deine Anfrage {$this->catalogRequest->number}",
            lines: [
                "du hast bei {$organization} etwas für {$this->catalogRequest->pickup_at->format('d.m.Y H:i')} bis {$this->catalogRequest->return_at->format('d.m.Y H:i')} angefragt.",
                'Bitte bestätige deine E-Mail-Adresse mit dem Knopf. Erst dann sehen wir deine Anfrage und melden uns bei dir.',
                'Über denselben Link siehst du später den Stand deiner Anfrage. Hast du nichts angefragt, ignoriere diese Mail einfach; die Anfrage wird dann nach einiger Zeit gelöscht.',
            ],
            url: $this->url,
            action: 'Anfrage bestätigen',
            greeting: 'Hallo '.MailText::escape($this->catalogRequest->name).',',
        );
    }
}

<?php

namespace Modules\Catalog\Notifications;

use App\Notifications\StocksNotification;
use App\Support\Notifications\MailText;
use App\Support\Notifications\NotificationMessage;
use Modules\Catalog\Models\CatalogRequest;

/**
 * Members with "catalog.requests": a guest confirmed a request (event "catalog.request_new",
 * push on and mail off by default).
 */
class NewRequestNotification extends StocksNotification
{
    public function __construct(public CatalogRequest $catalogRequest) {}

    public function event(): string
    {
        return 'catalog.request_new';
    }

    public function message(object $notifiable): NotificationMessage
    {
        $request = $this->catalogRequest;
        $positions = $request->items()->count();

        return new NotificationMessage(
            title: "Neue Anfrage {$request->number}",
            lines: array_values(array_filter([
                MailText::escape("{$request->name} ({$request->affiliation()}) fragt für {$request->pickup_at->format('d.m.Y H:i')} bis {$request->return_at->format('d.m.Y H:i')} an: {$request->purpose}."),
                $positions > 0 ? ($positions === 1 ? '1 Position' : "{$positions} Positionen").(filled($request->free_text) ? ' und ein Freitext.' : '.') : 'Nur Freitext.',
            ])),
            url: route('catalog.requests.show', $request),
            action: 'Anfrage öffnen',
            short: "{$request->name}: {$request->purpose}",
        );
    }
}

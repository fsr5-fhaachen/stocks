<?php

namespace Modules\Catalog\Actions;

use App\Models\User;
use App\Support\Notifications\NotificationEvents;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Notifications\NewRequestNotification;
use Modules\Catalog\Support\RequestBadge;

/**
 * The guest opened the link of the mail: the request is open for the members, who get "Neue
 * Anfrage". Without any member with "catalog.requests" it goes to the contact address.
 */
class ConfirmRequest
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(CatalogRequest $request): void
    {
        if ($request->status !== RequestStatus::Unconfirmed) {
            return;
        }

        $request->forceFill(['status' => RequestStatus::Open, 'confirmed_at' => now()])->save();
        RequestBadge::forget();

        if (NotificationEvents::isMuted()) {
            return;
        }
        $members = User::permission('catalog.requests')->where('is_disabled', false)->orderBy('id')->get();
        if ($members->isNotEmpty()) {
            Notification::send($members, new NewRequestNotification($request));
        } elseif ($address = $this->settings->get('legal.contact_email')) {
            Notification::route('mail', $address)->notify(new NewRequestNotification($request));
        }
    }
}

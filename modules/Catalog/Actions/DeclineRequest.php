<?php

namespace Modules\Catalog\Actions;

use App\Models\User;
use App\Support\Notifications\NotificationEvents;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Notifications\RequestDeclinedNotification;
use Modules\Catalog\Support\RequestBadge;

/**
 * Decline a request with an optional reason; the guest gets a mail with it. The link of the
 * confirmation mail shows the reason too until the request is deleted (catalog:prune). Only the
 * hash of that link is stored, so this mail carries no link of its own.
 */
class DeclineRequest
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, CatalogRequest $request, ?string $reason): void
    {
        $values = [
            'status' => RequestStatus::Declined,
            'decided_at' => now(),
            'decided_by' => $actor->id,
            'decline_reason' => filled($reason) ? trim($reason) : null,
        ];
        // one statement with the status as condition: two members declining at once send one mail
        if (CatalogRequest::whereKey($request->id)->where('status', RequestStatus::Open)->update($values) === 0) {
            throw ValidationException::withMessages(['request' => 'Die Anfrage ist nicht mehr offen.']);
        }
        $request->refresh();
        RequestBadge::forget();

        if (! NotificationEvents::isMuted()) {
            Notification::route('mail', $request->email)->notify(new RequestDeclinedNotification($request));
        }
    }
}

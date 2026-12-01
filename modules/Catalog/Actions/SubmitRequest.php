<?php

namespace Modules\Catalog\Actions;

use App\Support\Notifications\NotificationEvents;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Catalog\Notifications\ConfirmRequestNotification;
use Modules\Catalog\Support\CatalogEntries;
use Modules\Catalog\Support\RequestNumbers;

/**
 * Store a request of a guest as unconfirmed and send the mail with the confirmation link. The
 * positions are checked again: only entries the portal shows count; whether they are free does
 * not block (the members see it and can offer something else).
 */
class SubmitRequest
{
    public function __construct(private readonly CatalogEntries $entries, private readonly RequestNumbers $numbers) {}

    /**
     * @param  array{name: string, email: string, phone: string, purpose: string, faculty_id?: int|null, council_id?: int|null, is_external?: bool, free_text?: string|null, pickup_at: string, return_at: string, items?: list<array{id: int, quantity: int}>}  $data
     * @return array{0: CatalogRequest, 1: string} the request and its token for the link
     *
     * @throws ValidationException
     */
    public function handle(Portal $portal, array $data): array
    {
        $positions = collect($data['items'] ?? [])->map(function (array $position, int $index) use ($portal) {
            $entry = $this->entries->find($portal, (int) $position['id'])
                ?? throw ValidationException::withMessages(["items.{$index}" => 'Dieser Gegenstand ist im Verleih nicht (mehr) zu finden.']);

            return ['item_id' => $entry->id(), 'name' => $entry->name(), 'quantity' => min((int) $position['quantity'], max(1, $entry->total()))];
        })->unique('item_id')->values();

        if ($positions->isEmpty() && blank($data['free_text'] ?? null)) {
            throw ValidationException::withMessages(['items' => 'Wähle mindestens einen Gegenstand oder schreib, was ihr braucht.']);
        }

        $token = CatalogRequest::newToken();
        $request = DB::transaction(function () use ($portal, $data, $positions, $token) {
            $request = CatalogRequest::create([
                'number' => $this->numbers->next(),
                'portal' => $portal,
                'status' => RequestStatus::Unconfirmed,
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'phone' => $data['phone'],
                'faculty_id' => $data['faculty_id'] ?? null,
                'council_id' => $data['council_id'] ?? null,
                'is_external' => $data['is_external'] ?? false,
                'purpose' => $data['purpose'],
                'free_text' => filled($data['free_text'] ?? null) ? trim($data['free_text']) : null,
                'pickup_at' => Carbon::parse($data['pickup_at'])->setTimezone(config('app.timezone')),
                'return_at' => Carbon::parse($data['return_at'])->setTimezone(config('app.timezone')),
                'token_hash' => CatalogRequest::hashToken($token),
                'privacy_accepted_at' => now(),
            ]);
            $request->items()->createMany($positions->all());

            return $request;
        });

        if (! NotificationEvents::isMuted()) {
            Notification::route('mail', $request->email)->notify(new ConfirmRequestNotification($request, $request->url($token)));
        }

        return [$request, $token];
    }
}

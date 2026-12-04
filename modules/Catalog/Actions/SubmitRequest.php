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
use Modules\Catalog\Support\RequestNumbers;
use Modules\Catalog\Support\SelectionCheck;

/**
 * Store a request of a guest as unconfirmed and send the mail with the confirmation link. The
 * positions are checked again (SelectionCheck): only entries the portal shows count, found by any
 * of their pieces; whether they are free, or come with a box of the same request, does not block
 * (the members see it and can offer something else).
 */
class SubmitRequest
{
    public function __construct(private readonly SelectionCheck $selection, private readonly RequestNumbers $numbers) {}

    /**
     * @param  array{name: string, email: string, phone: string, purpose: string, faculty_id?: int|null, council_id?: int|null, is_external?: bool, free_text?: string|null, pickup_at: string, return_at: string, items?: list<array{id: int, quantity: int, box?: int|null}>}  $data
     * @return array{0: CatalogRequest, 1: string} the request and its token for the link
     *
     * @throws ValidationException
     */
    public function handle(Portal $portal, array $data): array
    {
        // found by any piece of their entry, two lines of one entry as one
        $lines = array_values($data['items'] ?? []);
        $positions = collect($this->selection->check($portal, $lines))->map(function (array $line) use ($lines) {
            if ($line['gone']) {
                $index = collect($lines)->search(fn (array $asked) => (int) $asked['id'] === $line['asked_ids'][0] && (isset($asked['box']) ? (int) $asked['box'] : null) === $line['box']);
                throw ValidationException::withMessages(["items.{$index}" => 'Dieser Gegenstand ist im Verleih nicht (mehr) zu finden.']);
            }

            return ['item_id' => $line['id'], 'name' => $line['name'], 'quantity' => $line['quantity']];
        });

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

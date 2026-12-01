<?php

namespace Modules\Catalog\Support;

use App\Actions\Inventory\CreateItem;
use App\Actions\Inventory\StockBook;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemStock;
use App\Support\Demo\DemoContext;
use App\Support\Demo\DemoPart;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Actions\AcceptRequest;
use Modules\Catalog\Actions\ConfirmRequest;
use Modules\Catalog\Actions\DeclineRequest;
use Modules\Catalog\Actions\SubmitRequest;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Loans\Models\Contact;
use Modules\Loans\Models\Council;
use Modules\Loans\Models\Faculty;

/**
 * Demo data of the public page (documentation/DEMO.md): both portals online (password "demo"),
 * equal pieces that become one entry with a quantity, about 60 % of the lendable items released
 * for everybody and some for councils only, boxes with public contents (some of it released on
 * its own too), and requests in every status. Runs after the loans, so the bars show their times.
 */
class CatalogDemo implements DemoPart
{
    /**
     * Password of the council portal in the demo.
     *
     * @var string
     */
    public const PASSWORD = 'demo';

    /**
     * Equal pieces: name => [category, count]. Each becomes one entry of the catalog.
     */
    private const EQUAL_PIECES = [
        'Stehtisch' => ['Möbel', 10],
        'Pavillon 3 × 3 m' => ['Möbel', 6],
        'Funkmikrofon Shure SLX' => ['Audio', 4],
        'Beamer Epson EB-W51' => ['Video', 3],
    ];

    /**
     * Requests per status (open ones include some without positions, only free text).
     */
    private const REQUESTS = ['unconfirmed' => 4, 'open' => 6, 'accepted' => 3, 'declined' => 2];

    private const NAMES = ['Lea Hartmann', 'Tim Brandt', 'Nora Vogel', 'Jan Keller', 'Sophie Arnold', 'Mehmet Demir', 'Lina Roth', 'Erik Sommer', 'Hanna Busch', 'Moritz Winter', 'Amira Haddad', 'Finn Lorenz', 'Paula Engel', 'Ole Simon', 'Marie Kuhn'];

    private const PURPOSES = ['Sommerfest der Fachschaft', 'Erstiwoche', 'Spieleabend im Wohnheim', 'Infostand im Foyer', 'Vortrag mit Diskussion', 'Grillabend', 'Hochzeit einer Kommilitonin', 'Filmabend'];

    private const FREE_TEXTS = ['Habt ihr auch eine Popcornmaschine?', 'Wir bräuchten noch etwa 50 Becher, falls ihr welche habt.', 'Können wir das Material schon am Vorabend abholen?', 'Ein Verlängerungskabel wäre super.'];

    private DemoContext $demo;

    public function __construct(
        private readonly CreateItem $createItem,
        private readonly CatalogEntries $entries,
        private readonly SubmitRequest $submit,
        private readonly ConfirmRequest $confirm,
        private readonly AcceptRequest $accept,
        private readonly DeclineRequest $decline,
        private readonly Settings $settings,
        private readonly StockBook $stock,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function run(DemoContext $demo): void
    {
        $this->demo = $demo;
        $this->settings->set([
            'catalog.public_enabled' => true,
            'catalog.councils_enabled' => true,
            'catalog.councils_password' => Hash::make(self::PASSWORD),
            'catalog.intro' => 'Wir leihen Technik, Möbel und Spiele an Studierende und Fachschaften. Stöbere im Katalog und schick uns eine Anfrage.',
            'organization.website' => 'https://example.com',
        ]);

        try {
            $this->createEqualPieces();
            $this->release();
            $this->createBoxOfOneBulkItem();
            $this->createRequests();
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Equal pieces in one compartment each, the first with a photo.
     */
    private function createEqualPieces(): void
    {
        $condition = ItemCondition::where('name', 'gut')->firstOrFail();
        foreach (self::EQUAL_PIECES as $name => [$category, $count]) {
            $place = $this->demo->pick($this->demo->tagged('compartment'));
            $categoryId = Category::where('name', $category)->value('id');
            for ($index = 0; $index < $count; $index++) {
                $item = $this->createItem->handle($this->demo->actor, ['name' => $name, 'kind' => 'single', 'category_id' => $categoryId], $condition, $place, $place);
                if ($index === 0) {
                    $this->demo->photo($item, $name);
                }
            }
        }
    }

    /**
     * Release: the equal pieces for both portals; of the other lendable items 60 % for
     * everybody, of those a third also for councils, and one in ten for councils only. Boxes
     * get public contents. Written as query (like a bulk edit before the module existed), so the
     * audit log stays short.
     */
    private function release(): void
    {
        Item::whereIn('name', array_keys(self::EQUAL_PIECES))->update(['catalog_public' => true, 'catalog_councils' => true]);

        $consumables = Category::where('name', 'Verbrauch')->value('id');
        $candidates = Item::query()->active()->whereNull('container_id')
            ->whereNotIn('name', array_keys(self::EQUAL_PIECES))
            ->where(fn ($query) => $query->whereNull('category_id')->orWhere('category_id', '!=', $consumables))
            ->whereHas('condition', fn ($query) => $query->where('is_defect', false))
            ->orderBy('id')->get();

        foreach ($candidates as $item) {
            $public = $this->demo->chance(0.6);
            $councils = $public ? $this->demo->chance(0.35) : $this->demo->chance(0.1);
            if ($public || $councils) {
                $item->forceFill([
                    'catalog_public' => $public,
                    'catalog_councils' => $councils,
                    'public_contents' => $item->is_container ? true : $item->public_contents,
                ])->saveQuietly();
            }
        }

        // released boxes whose contents are partly released on their own too: box and content
        // can then both be in a cart (documentation/CATALOG.md#boxen-und-inhalt)
        $boxes = Item::query()->active()->where('is_container', true)->where('catalog_public', true)->orderBy('id')->get();
        foreach ($boxes as $box) {
            foreach ($box->contents()->active()->where('is_container', false)->orderBy('id')->get() as $content) {
                if ($this->demo->chance(0.3)) {
                    $content->forceFill(['catalog_public' => true])->saveQuietly();
                }
            }
        }
    }

    /**
     * A released box with public contents that holds only pieces of a released bulk item (half of
     * its stock from a place): parts of it and a line of the same item make the whole box be taken
     * (documentation/CATALOG.md#boxen-und-inhalt).
     */
    private function createBoxOfOneBulkItem(): void
    {
        $stock = ItemStock::query()->whereNotNull('location_id')->where('quantity', '>=', 20)
            ->whereHas('item', fn ($query) => $query->active()->where('kind', 'bulk')->where('catalog_public', true))
            ->orderBy('id')->first();
        if ($stock === null) {
            return;
        }
        $item = $stock->item;
        $condition = ItemCondition::where('name', 'gut')->firstOrFail();
        $box = $this->createItem->handle($this->demo->actor, ['name' => "Kiste {$item->name}", 'kind' => 'single', 'is_container' => true], $condition, $stock->location, $stock->location);
        $box->forceFill(['catalog_public' => true, 'public_contents' => true])->saveQuietly();
        $this->stock->transfer($this->demo->actor, $item, $stock->location, $box, intdiv($stock->quantity, 2), 'Kiste gepackt');
    }

    /**
     * Requests through the actions at their own time: sent in the last two weeks, for the next
     * weeks; confirmed, accepted (draft loan) or declined a little later.
     */
    private function createRequests(): void
    {
        $faculties = Faculty::where('is_active', true)->get()->all();
        $councils = Council::where('is_active', true)->get()->all();
        $contacts = Contact::whereNotNull('email')->whereNotNull('phone')->orderBy('id')->get()->all();

        $index = 0;
        foreach (self::REQUESTS as $status => $count) {
            for ($number = 0; $number < $count; $number++, $index++) {
                $portal = $index % 4 === 3 ? Portal::Councils : Portal::Public;
                $sent = $this->demo->today->subDays($this->demo->int(1, 14))->setTime($this->demo->int(8, 22), $this->demo->int(0, 59));
                $pickup = $this->demo->today->addDays($this->demo->int(3, 30))->setTime($this->demo->pick([10, 12, 14, 16]), 0);
                // accepted requests come from people the loans know (the contact is found by the
                // e-mail), so accepting adds no contact; one open request does too
                $known = $status === 'accepted' || ($status === 'open' && $number === 1) ? $this->demo->pick($contacts) : null;
                $request = $this->at($sent, fn () => $this->submit($portal, $index, $pickup, $faculties, $councils, $known, freeTextOnly: $status === 'open' && $number === 0));
                if ($request === null || $status === 'unconfirmed') {
                    continue;
                }

                $this->at($sent->addMinutes($this->demo->int(2, 90)), fn () => $this->confirm->handle($request));
                $decided = $sent->addHours($this->demo->int(4, 48));
                if ($status === 'accepted') {
                    $this->at($decided, fn () => $this->tryTo(fn () => $this->accept->handle($this->demo->actor, $request->refresh())));
                } elseif ($status === 'declined') {
                    $reason = $number === 0 ? 'Leider ist an dem Wochenende schon alles verliehen.' : null;
                    $this->at($decided, fn () => $this->decline->handle($this->demo->actor, $request->refresh(), $reason));
                }
            }
        }
    }

    /**
     * Send one request with one to three positions of the portal (or free text only).
     *
     * @param  list<Faculty>  $faculties
     * @param  list<Council>  $councils
     * @param  Contact|null  $known  a contact of the loans who sends it
     */
    private function submit(Portal $portal, int $index, CarbonImmutable $pickup, array $faculties, array $councils, ?Contact $known, bool $freeTextOnly): ?CatalogRequest
    {
        $entries = $this->entries->all($portal)->values()->all();
        $positions = [];
        if (! $freeTextOnly && $entries !== []) {
            foreach (range(1, $this->demo->int(1, 3)) as $ignored) {
                $entry = $this->demo->pick($entries);
                $positions[] = ['id' => $entry->id(), 'quantity' => $this->demo->int(1, max(1, min(4, $entry->total())))];
            }
        }
        $name = $known->name ?? self::NAMES[$index % count(self::NAMES)];
        $external = $portal === Portal::Public && $this->demo->chance(0.25);
        $faculty = $portal === Portal::Public && ! $external ? $this->demo->pick($faculties) : null;

        try {
            [$request] = $this->submit->handle($portal, [
                'name' => $name,
                'email' => $known->email ?? mb_strtolower(str_replace(' ', '.', $name)).'@example.com',
                'phone' => $known->phone ?? '0176 '.$this->demo->int(1000000, 9999999),
                'purpose' => $this->demo->pick(self::PURPOSES),
                'free_text' => $freeTextOnly || $this->demo->chance(0.3) ? $this->demo->pick(self::FREE_TEXTS) : null,
                'pickup_at' => $pickup->toIso8601String(),
                'return_at' => $pickup->addDays($this->demo->int(1, 3))->toIso8601String(),
                'items' => $positions,
                'is_external' => $external,
                'faculty_id' => $faculty?->id,
                'council_id' => $faculty?->council_id ?? ($portal === Portal::Councils ? $this->demo->pick($councils)->id : null),
            ]);
        } catch (ValidationException) {
            return null;
        }

        return $request;
    }

    /**
     * Try a step; a request whose positions are all taken stays open.
     */
    private function tryTo(callable $step): void
    {
        try {
            $step();
        } catch (ValidationException) {
            // left as it is
        }
    }

    /**
     * Run something at a given time of the demo.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function at(CarbonImmutable $time, callable $callback): mixed
    {
        Carbon::setTestNow($time);

        try {
            return $callback();
        } finally {
            Carbon::setTestNow();
        }
    }
}

<?php

namespace Modules\Catalog\Tests;

use App\Actions\Inventory\StockBook;
use App\Models\Item;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Actions\SubmitRequest;
use Modules\Catalog\Enums\Portal;
use Modules\Catalog\Enums\RequestStatus;
use Modules\Catalog\Models\CatalogRequest;
use Modules\Loans\Models\LoanItem;

/**
 * Boxes and what lies in them (documentation/CATALOG.md#boxen-und-inhalt): released contents are
 * entries, parts can be chosen from a box, the check of the cart and accepting never book twice.
 */
class BoxSelectionTest extends CatalogTestCase
{
    public function test_released_items_in_a_box_are_entries_and_the_box_is_not_named(): void
    {
        $box = $this->item(['name' => 'Geheimkiste', 'is_container' => true]);
        $this->released(['name' => 'Stehtisch']);
        $this->released(['name' => 'Stehtisch', 'container_id' => $box->id, 'location_id' => null]);

        $this->get('/verleih')->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.name', 'Stehtisch')
            ->where('entries.0.total', 2));
        $this->get('/verleih')->assertDontSee('Geheimkiste');
    }

    public function test_missing_items_are_left_out(): void
    {
        $item = $this->released(['name' => 'Beamer']);
        $loan = $this->confirmed([$item]);
        LoanItem::where('loan_id', $loan->id)->update(['missing_item_id' => $item->id]);
        $item->forceFill(['location_id' => null])->saveQuietly();

        $this->get('/verleih')->assertInertia(fn (Assert $page) => $page->has('entries', 0));
    }

    public function test_an_old_link_of_an_entry_leads_to_its_current_id(): void
    {
        $first = $this->released(['name' => 'Stehtisch']);
        $second = $this->released(['name' => 'Stehtisch']);
        $first->forceFill(['catalog_public' => false])->save();

        $this->get("/verleih/g/{$first->id}?from=x")->assertRedirect("/verleih/g/{$second->id}?from=x");
    }

    public function test_the_check_shows_contents_of_a_chosen_box_under_it(): void
    {
        $box = $this->released(['name' => 'Partybox', 'is_container' => true, 'public_contents' => true]);
        $inBox = $this->released(['name' => 'Lautsprecher', 'container_id' => $box->id, 'location_id' => null]);
        $loose = $this->released(['name' => 'Lautsprecher']);
        $cable = $this->item(['name' => 'Kabel', 'container_id' => $box->id, 'location_id' => null]);

        $lines = $this->getJson('/verleih/auswahl?'.http_build_query(['items' => [
            ['id' => $inBox->id, 'quantity' => 2],
            ['id' => $box->id, 'quantity' => 1],
            ['id' => $cable->id, 'quantity' => 1, 'box' => $box->id],
        ]]))->assertOk()->json('lines');

        $this->assertSame($loose->id < $inBox->id ? $loose->id : $inBox->id, $lines[0]['id']);
        // the wish of 2 counts the one in the box
        $this->assertSame(2, $lines[0]['max']);
        $this->assertSame([['id' => $box->id, 'name' => 'Partybox', 'quantity' => 1]], $lines[0]['from_boxes']);
        $this->assertSame(1, $lines[0]['loose']);
        $this->assertSame(['type' => 'covered', 'text' => '1 aus „Partybox“, 1 einzeln.'], $lines[0]['notes'][0]);
        $this->assertSame('box', $lines[1]['kind']);
        $this->assertNull($lines[1]['covered_by']);
        $this->assertSame('Kabel (aus „Partybox“)', $lines[2]['name']);
        $this->assertSame($box->id, $lines[2]['covered_by']);
        $this->assertSame(0, $lines[2]['max']);
        // names and quantities only
        $this->assertArrayNotHasKey('number', $lines[0]);
        $this->assertStringNotContainsString($box->number, json_encode($lines));
    }

    public function test_a_box_with_lent_contents_stays_free_with_a_note(): void
    {
        $box = $this->released(['name' => 'Partybox', 'is_container' => true]);
        $inside = $this->item(['name' => 'Kabel', 'container_id' => $box->id, 'location_id' => null]);
        $this->confirmed([$inside], now()->addDays(2), now()->addDays(4));
        $period = ['from' => now()->addDays(3)->toIso8601String(), 'to' => now()->addDays(5)->toIso8601String()];

        $line = $this->getJson('/verleih/auswahl?'.http_build_query(['items' => [['id' => $box->id, 'quantity' => 1]], ...$period]))->json('lines.0');

        $this->assertSame(1, $line['free']);
        $this->assertSame('partial', $line['notes'][0]['type']);
        $this->get('/verleih?'.http_build_query($period))->assertInertia(fn (Assert $page) => $page->where('entries.0.free', 1));
    }

    public function test_parts_can_be_chosen_only_from_boxes_with_public_contents(): void
    {
        $box = $this->released(['name' => 'Werkzeugkoffer', 'is_container' => true, 'public_contents' => true]);
        $hammer = $this->item(['name' => 'Hammer', 'container_id' => $box->id, 'location_id' => null]);
        $hammer->components()->create(['name' => 'Stiel', 'quantity' => 1, 'position' => 1]);
        $cups = $this->item(['name' => 'Becher', 'kind' => 'bulk', 'quantity' => 12, 'unit' => 'Stück', 'container_id' => $box->id, 'location_id' => null]);

        $this->get("/verleih/g/{$box->id}")->assertInertia(fn (Assert $page) => $page
            ->where('entry.contents.0.id', $hammer->id)
            ->where('entry.contents.0.components', ['1 × Stiel'])
            ->where('entry.contents.1.id', $cups->id)
            ->where('entry.contents.1.kind', 'bulk')
            ->where('entry.contents.1.quantity', 12));

        $lines = $this->getJson('/verleih/auswahl?'.http_build_query(['items' => [
            ['id' => $cups->id, 'quantity' => 20, 'box' => $box->id],
            ['id' => $hammer->id, 'quantity' => 1, 'box' => $box->id],
        ]]))->json('lines');
        $this->assertSame(12, $lines[0]['quantity']);
        $this->assertSame(12, $lines[0]['max']);
        $this->assertNull($lines[1]['covered_by']);

        $box->forceFill(['public_contents' => false])->save();
        $this->assertTrue($this->getJson('/verleih/auswahl?'.http_build_query(['items' => [['id' => $hammer->id, 'quantity' => 1, 'box' => $box->id]]]))->json('lines.0.gone'));
    }

    public function test_sending_stores_the_current_entry_and_parts_with_the_box_name(): void
    {
        $first = $this->released(['name' => 'Stehtisch']);
        $second = $this->released(['name' => 'Stehtisch']);
        $box = $this->released(['name' => 'Werkzeugkoffer', 'is_container' => true, 'public_contents' => true]);
        $hammer = $this->item(['name' => 'Hammer', 'container_id' => $box->id, 'location_id' => null]);
        $first->forceFill(['catalog_public' => false])->save();

        $request = $this->submit([['id' => $first->id, 'quantity' => 1], ['id' => $second->id, 'quantity' => 1], ['id' => $hammer->id, 'quantity' => 1, 'box' => $box->id]]);

        $this->assertSame([[$second->id, 'Stehtisch', 1], [$hammer->id, 'Hammer (aus „Werkzeugkoffer“)', 1]], $request->items()->orderBy('id')->get()->map(fn ($position) => [$position->item_id, $position->name, $position->quantity])->all());
    }

    public function test_accepting_books_the_box_first_and_nothing_twice(): void
    {
        $box = $this->released(['name' => 'Partybox', 'is_container' => true, 'public_contents' => true]);
        $inBox = $this->released(['name' => 'Lautsprecher', 'container_id' => $box->id, 'location_id' => null]);
        $loose = $this->released(['name' => 'Lautsprecher']);
        $cable = $this->item(['name' => 'Kabel', 'container_id' => $box->id, 'location_id' => null]);

        // the content first: before, the box failed as it held a position already
        $request = $this->submit([['id' => $inBox->id, 'quantity' => 2], ['id' => $cable->id, 'quantity' => 1, 'box' => $box->id], ['id' => $box->id, 'quantity' => 1]], open: true);
        $admin = $this->admin();
        $this->actingAs($admin)->get("/catalog/requests/{$request->id}")->assertInertia(fn (Assert $page) => $page
            ->where('request.items.0.notes.0', "1 aus {$box->number} Partybox, 1 einzeln.")
            ->where('request.items.1.notes.0', "kommt mit {$box->number} Partybox mit."));

        // what comes with the box is no warning
        $this->actingAs($admin)->post("/catalog/requests/{$request->id}/accept")->assertRedirect()->assertSessionMissing('warning');

        $this->assertEqualsCanonicalizing([$box->id, $loose->id], $request->refresh()->loan->loanItems()->whereNull('parent_id')->pluck('item_id')->all());
    }

    public function test_accepting_takes_free_loose_pieces_before_pieces_in_a_box(): void
    {
        $box = $this->item(['name' => 'Kiste', 'is_container' => true]);
        $inBox = $this->released(['name' => 'Stehtisch', 'container_id' => $box->id, 'location_id' => null]);
        $loose = $this->released(['name' => 'Stehtisch']);
        $taken = $this->released(['name' => 'Stehtisch']);
        $request = $this->submit([['id' => $inBox->id, 'quantity' => 2]], open: true);
        $this->confirmed([$taken], $request->pickup_at->copy(), $request->return_at->copy());

        $this->actingAs($this->admin())->post("/catalog/requests/{$request->id}/accept")->assertRedirect();

        $this->assertEqualsCanonicalizing([$loose->id, $inBox->id], $request->refresh()->loan->loanItems()->pluck('item_id')->all());
    }

    public function test_a_line_counts_what_a_chosen_box_brings_and_keeps_its_wish(): void
    {
        [$box, $cups] = $this->partyBox(cupsInBox: 1, cupsOnShelf: 299);

        $line = $this->check([['id' => $cups->id, 'quantity' => 300], ['id' => $box->id, 'quantity' => 1]])[0];
        $this->assertSame([300, 300, 299, 1], [$line['quantity'], $line['max'], $line['loose'], $line['from_boxes'][0]['quantity']]);
        $this->assertSame('1 aus „Partybox“, 299 einzeln.', $line['notes'][0]['text']);

        // less than the box holds: the wish stays, everything comes with the box
        $line = $this->check([['id' => $box->id, 'quantity' => 1], ['id' => $cups->id, 'quantity' => 1]])[1];
        $this->assertSame([1, 0], [$line['quantity'], $line['loose']]);
        $this->assertSame('Kommt mit „Partybox“ mit.', $line['notes'][0]['text']);

        // without the box the whole wish is loose again
        $line = $this->check([['id' => $cups->id, 'quantity' => 300]])[0];
        $this->assertSame([[], 300], [$line['from_boxes'], $line['loose']]);
        $this->assertSame([], $line['notes']);
    }

    public function test_a_wish_below_the_contents_of_the_box_names_what_is_in_it(): void
    {
        [$box, $cups] = $this->partyBox(cupsInBox: 12, cupsOnShelf: 20);

        $line = $this->check([['id' => $box->id, 'quantity' => 1], ['id' => $cups->id, 'quantity' => 5]])[1];
        $this->assertSame([5, 0], [$line['quantity'], $line['loose']]);
        $this->assertSame('Kommen alle mit „Partybox“ mit (12 darin).', $line['notes'][0]['text']);
    }

    public function test_several_boxes_bring_pieces_of_one_entry(): void
    {
        [$first, $cups] = $this->partyBox(cupsInBox: 1, cupsOnShelf: 100);
        $second = $this->released(['name' => 'Becherkiste', 'is_container' => true]);
        app(StockBook::class)->receive($this->admin(), $cups, 12, $second);

        $line = $this->check([['id' => $first->id, 'quantity' => 1], ['id' => $second->id, 'quantity' => 1], ['id' => $cups->id, 'quantity' => 50]])[2];
        $this->assertSame(37, $line['loose']);
        $this->assertCount(2, $line['from_boxes']);
        $this->assertSame('1 aus „Partybox“, 12 aus „Becherkiste“, 37 einzeln.', $line['notes'][0]['text']);
    }

    public function test_a_box_in_a_chosen_box_counts_its_stock_once(): void
    {
        $outer = $this->released(['name' => 'Partybox', 'is_container' => true]);
        $inner = $this->released(['name' => 'Becherdose', 'is_container' => true, 'container_id' => $outer->id, 'location_id' => null]);
        $cups = $this->released(['name' => 'Becher', 'kind' => 'bulk', 'quantity' => 0, 'unit' => 'Stück']);
        app(StockBook::class)->receive($this->admin(), $cups, 10, $inner);
        app(StockBook::class)->receive($this->admin(), $cups, 90, $this->shelf);

        $lines = $this->check([['id' => $outer->id, 'quantity' => 1], ['id' => $inner->id, 'quantity' => 1], ['id' => $cups->id, 'quantity' => 30]]);
        $this->assertSame($outer->id, $lines[1]['covered_by']);
        $this->assertSame([['id' => $outer->id, 'name' => 'Partybox', 'quantity' => 10]], $lines[2]['from_boxes']);
        $this->assertSame(20, $lines[2]['loose']);
    }

    public function test_a_part_that_is_a_box_brings_its_contents(): void
    {
        $box = $this->released(['name' => 'Werkzeugkoffer', 'is_container' => true, 'public_contents' => true]);
        $case = $this->item(['name' => 'Bitkasten', 'is_container' => true, 'container_id' => $box->id, 'location_id' => null]);
        $cups = $this->released(['name' => 'Becher', 'kind' => 'bulk', 'quantity' => 0, 'unit' => 'Stück']);
        app(StockBook::class)->receive($this->admin(), $cups, 4, $case);
        app(StockBook::class)->receive($this->admin(), $cups, 20, $this->shelf);

        $line = $this->check([['id' => $case->id, 'quantity' => 1, 'box' => $box->id], ['id' => $cups->id, 'quantity' => 10]])[1];
        $this->assertSame([['id' => $case->id, 'name' => 'Bitkasten', 'quantity' => 4]], $line['from_boxes']);
        $this->assertSame(6, $line['loose']);
    }

    public function test_parts_chosen_from_a_box_count_towards_the_line(): void
    {
        $box = $this->released(['name' => 'Partybox', 'is_container' => true, 'public_contents' => true]);
        $cups = $this->released(['name' => 'Becher', 'kind' => 'bulk', 'quantity' => 0, 'unit' => 'Stück']);
        app(StockBook::class)->receive($this->admin(), $cups, 12, $box);
        app(StockBook::class)->receive($this->admin(), $cups, 300, $this->shelf);
        $inBox = $this->released(['name' => 'Lautsprecher', 'container_id' => $box->id, 'location_id' => null]);
        $this->released(['name' => 'Lautsprecher']);
        $this->released(['name' => 'Lautsprecher']);

        $lines = $this->check([
            ['id' => $cups->id, 'quantity' => 5, 'box' => $box->id],
            ['id' => $cups->id, 'quantity' => 300],
            ['id' => $inBox->id, 'quantity' => 1, 'box' => $box->id],
            ['id' => $inBox->id, 'quantity' => 2],
        ]);
        $this->assertSame([5, 295], [$lines[1]['from_boxes'][0]['quantity'], $lines[1]['loose']]);
        $this->assertSame('5 aus „Partybox“, 295 einzeln.', $lines[1]['notes'][0]['text']);
        $this->assertSame(1, $lines[3]['loose']);

        // accepting books the part and only the rest, never the piece of the part twice
        $request = $this->submit([
            ['id' => $cups->id, 'quantity' => 5, 'box' => $box->id],
            ['id' => $cups->id, 'quantity' => 300],
            ['id' => $inBox->id, 'quantity' => 1, 'box' => $box->id],
            ['id' => $inBox->id, 'quantity' => 2],
        ], open: true);
        $this->actingAs($this->admin())->post("/catalog/requests/{$request->id}/accept")->assertSessionMissing('warning');
        $rows = $request->refresh()->loan->loanItems()->whereNull('parent_id')->get();
        // the part (5) and the rest (295) end in one row of the bulk item
        $this->assertSame(300, (int) $rows->where('item_id', $cups->id)->sum('quantity'));
        $speakers = $rows->filter(fn ($row) => $row->item->name === 'Lautsprecher');
        $this->assertCount(2, $speakers);
        $this->assertCount(2, $speakers->pluck('item_id')->unique());
    }

    public function test_the_short_note_compares_the_whole_wish(): void
    {
        [$box, $cups] = $this->partyBox(cupsInBox: 1, cupsOnShelf: 299);
        $lent = $this->confirmed([[$cups->refresh(), 10]], now()->addDays(2), now()->addDays(4));
        $period = ['from' => now()->addDays(3)->toIso8601String(), 'to' => now()->addDays(5)->toIso8601String()];

        $line = $this->check([['id' => $box->id, 'quantity' => 1], ['id' => $cups->id, 'quantity' => 300]], $period)[1];
        $this->assertSame(290, $line['free']);
        $this->assertSame('short', $line['notes'][1]['type']);
        $line = $this->check([['id' => $box->id, 'quantity' => 1], ['id' => $cups->id, 'quantity' => 290]], $period)[1];
        $this->assertCount(1, $line['notes']);
        $this->assertNotNull($lent);
    }

    public function test_accepting_books_the_wish_minus_what_the_box_brings_and_sending_stores_the_wish(): void
    {
        [$box, $cups] = $this->partyBox(cupsInBox: 1, cupsOnShelf: 299);
        $request = $this->submit([['id' => $cups->id, 'quantity' => 300], ['id' => $box->id, 'quantity' => 1]], open: true);
        $this->assertSame(300, $request->items()->where('item_id', $cups->id)->value('quantity'));

        $this->actingAs($this->admin())->post("/catalog/requests/{$request->id}/accept")->assertSessionMissing('warning');

        $rows = $request->refresh()->loan->loanItems()->whereNull('parent_id')->get();
        $this->assertSame(1, $rows->where('item_id', $box->id)->count());
        $this->assertSame(299, (int) $rows->firstWhere('item_id', $cups->id)->quantity);
    }

    public function test_accepting_books_nothing_extra_when_the_box_brings_enough(): void
    {
        [$box, $cups] = $this->partyBox(cupsInBox: 12, cupsOnShelf: 20);
        $request = $this->submit([['id' => $cups->id, 'quantity' => 5], ['id' => $box->id, 'quantity' => 1]], open: true);
        $admin = $this->admin();
        $this->actingAs($admin)->get("/catalog/requests/{$request->id}")->assertInertia(fn (Assert $page) => $page
            ->where('request.items.0.notes.0', "Kommen alle mit {$box->number} Partybox mit (12 darin)."));

        $this->actingAs($admin)->post("/catalog/requests/{$request->id}/accept")->assertSessionMissing('warning');

        $this->assertSame([$box->id], $request->refresh()->loan->loanItems()->whereNull('parent_id')->pluck('item_id')->all());
    }

    /**
     * A released box with cups in it and a released bulk entry of cups beside it.
     *
     * @return array{0: Item, 1: Item}
     */
    private function partyBox(int $cupsInBox, int $cupsOnShelf): array
    {
        $box = $this->released(['name' => 'Partybox', 'is_container' => true]);
        $cups = $this->released(['name' => 'Becher', 'kind' => 'bulk', 'quantity' => 0, 'unit' => 'Stück']);
        app(StockBook::class)->receive($this->admin(), $cups, $cupsInBox, $box);
        app(StockBook::class)->receive($this->admin(), $cups, $cupsOnShelf, $this->shelf);

        return [$box, $cups->refresh()];
    }

    /**
     * Lines of the check of the public portal.
     *
     * @param  list<array{id: int, quantity: int, box?: int}>  $items
     * @param  array{from?: string, to?: string}  $period
     * @return list<array<string, mixed>>
     */
    private function check(array $items, array $period = []): array
    {
        return $this->getJson('/verleih/auswahl?'.http_build_query(['items' => $items, ...$period]))->assertOk()->json('lines');
    }

    /**
     * A request of the public portal, optionally confirmed (open).
     *
     * @param  list<array{id: int, quantity: int, box?: int}>  $items
     */
    private function submit(array $items, bool $open = false): CatalogRequest
    {
        [$request] = app(SubmitRequest::class)->handle(Portal::Public, $this->requestFields($items));
        if ($open) {
            $request->forceFill(['status' => RequestStatus::Open, 'confirmed_at' => now()])->save();
        }

        return $request->refresh();
    }
}

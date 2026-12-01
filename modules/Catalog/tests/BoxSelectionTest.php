<?php

namespace Modules\Catalog\Tests;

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
        $this->assertSame(1, $lines[0]['max']);
        $this->assertSame('covered', $lines[0]['notes'][0]['type']);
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
            ->where('request.items.0.notes.0', "1 Stück kommen zusätzlich mit {$box->number} Partybox mit.")
            ->where('request.items.1.notes.0', "kommt mit {$box->number} Partybox mit."));

        $this->actingAs($admin)->post("/catalog/requests/{$request->id}/accept")->assertRedirect()->assertSessionHas('warning');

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

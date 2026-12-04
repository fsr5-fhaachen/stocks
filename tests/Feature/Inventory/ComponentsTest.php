<?php

namespace Tests\Feature\Inventory;

use App\Models\Item;
use App\Models\ItemComponent;
use App\Models\ItemUnit;
use App\Support\Inventory\BoxContents;
use Tests\TestCase;

/**
 * Components of an item ("Bestandteile"): single items and boxes with the switch, bulk sets by
 * their unit; checking them ("Prüfen") and showing them on the public page and in the box pdf.
 */
class ComponentsTest extends TestCase
{
    public function test_admins_mark_units_whose_bulk_items_are_sets(): void
    {
        $this->actingAs($this->admin())->post('/inventory/units', ['name' => 'Besteck-Sets', 'has_components' => true])->assertSessionHasNoErrors();

        $this->assertTrue(ItemUnit::hasComponents('Besteck-Sets'));
        $this->assertFalse(ItemUnit::hasComponents('Stück'));
        $this->actingAs($this->admin())->get('/inventory/units')
            ->assertInertia(fn ($page) => $page->where('units', fn ($units) => collect($units)->firstWhere('name', 'Besteck-Sets')['has_components'] === true));
    }

    public function test_the_form_stores_the_components_of_a_single_item_in_order(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $this->actingAs($actor)->post('/inventory/items', [
            'name' => 'Werkzeugkoffer', 'kind' => 'single', 'condition_id' => $this->conditionId('gut'),
            'components' => [['name' => 'Hammer', 'quantity' => 1], ['name' => ' Schraubendreher ', 'quantity' => 6]],
        ])->assertSessionHasNoErrors();

        $case = Item::firstWhere('name', 'Werkzeugkoffer');
        $this->assertSame([['Hammer', 1], ['Schraubendreher', 6]], $case->components->map(fn ($component) => [$component->name, $component->quantity])->all());
        // a first list counts as complete
        $this->assertNotNull($case->components_checked_at);
        $this->actingAs($actor)->get("/inventory/items/{$case->id}/edit")
            ->assertInertia(fn ($page) => $page->where('item.components.1', ['name' => 'Schraubendreher', 'quantity' => 6]));
    }

    public function test_changing_the_list_keeps_what_is_missing_of_a_line_with_the_same_name(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $case = Item::factory()->create(['name' => 'Werkzeugkoffer']);
        $hammer = $case->components()->create(['position' => 0, 'name' => 'Hammer', 'quantity' => 2, 'missing' => 1]);
        $case->components()->create(['position' => 1, 'name' => 'Zange', 'quantity' => 1, 'missing' => 0]);

        $this->actingAs($actor)->put("/inventory/items/{$case->id}", [
            'name' => 'Werkzeugkoffer', 'kind' => 'single',
            'components' => [['name' => 'Säge', 'quantity' => 1], ['name' => 'Hammer', 'quantity' => 2]],
        ])->assertSessionHasNoErrors();

        $case->refresh();
        $this->assertSame(['Säge', 'Hammer'], $case->components->pluck('name')->all());
        $this->assertSame(1, $case->components->firstWhere('name', 'Hammer')->missing);
        $this->assertSame($hammer->id, $case->components->firstWhere('name', 'Hammer')->id);

        // without the field the list stays, an empty list removes it
        $this->actingAs($actor)->put("/inventory/items/{$case->id}", ['name' => 'Werkzeugkoffer', 'kind' => 'single'])->assertSessionHasNoErrors();
        $this->assertSame(2, $case->components()->count());
        $this->actingAs($actor)->put("/inventory/items/{$case->id}", ['name' => 'Werkzeugkoffer', 'kind' => 'single', 'components' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, $case->components()->count());
    }

    public function test_bulk_items_have_components_only_when_their_unit_has_them(): void
    {
        ItemUnit::create(['name' => 'Besteck-Sets', 'has_components' => true]);
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $rows = [['name' => 'Messer', 'quantity' => 1], ['name' => 'Gabel', 'quantity' => 1]];
        $gut = $this->conditionId('gut');

        $this->actingAs($actor)->post('/inventory/items', ['name' => 'Besteck', 'kind' => 'bulk', 'quantity' => 10, 'unit' => 'Besteck-Sets', 'condition_id' => $gut, 'components' => $rows])->assertSessionHasNoErrors();
        $this->actingAs($actor)->post('/inventory/items', ['name' => 'Becher', 'kind' => 'bulk', 'quantity' => 10, 'unit' => 'Stück', 'condition_id' => $gut, 'components' => $rows])->assertSessionHasNoErrors();

        $sets = Item::firstWhere('name', 'Besteck');
        $this->assertSame(2, $sets->components()->count());
        // sets have no check, "missing" alone counts
        $this->assertNull($sets->components_checked_at);
        $this->assertSame(0, Item::firstWhere('name', 'Becher')->components()->count());
    }

    public function test_the_list_is_checked_for_names_and_quantities(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');

        $this->actingAs($actor)->post('/inventory/items', [
            'name' => 'Koffer', 'kind' => 'single', 'condition_id' => $this->conditionId('gut'),
            'components' => [['name' => '', 'quantity' => 1], ['name' => 'Zange', 'quantity' => 0]],
        ])->assertSessionHasErrors(['components.0.name', 'components.1.quantity']);
    }

    public function test_checking_a_single_item_marks_it_complete_or_not(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.move');
        $case = Item::factory()->create(['components_checked_at' => now()->subWeek()]);
        $hammer = $case->components()->create(['position' => 0, 'name' => 'Hammer', 'quantity' => 2, 'missing' => 0]);

        $this->actingAs($actor)->post("/inventory/items/{$case->id}/components/check", ['missing' => [$hammer->id => 1]])
            ->assertSessionHas('success', 'Es fehlen 1 Hammer.');
        $this->assertSame(1, $hammer->fresh()->missing);
        $this->assertNull($case->fresh()->components_checked_at);
        $this->actingAs($actor)->get("/inventory/items/{$case->id}")
            ->assertInertia(fn ($page) => $page->where('item.components.0.missing', 1)->where('item.components_complete', false));

        $this->actingAs($actor)->post("/inventory/items/{$case->id}/components/check", ['missing' => [$hammer->id => 3]])
            ->assertSessionHasErrors("missing.{$hammer->id}");

        $this->actingAs($actor)->post("/inventory/items/{$case->id}/components/check", ['missing' => [$hammer->id => 0]])
            ->assertSessionHas('success', "{$case->number} ist vollständig.");
        $this->assertNotNull($case->fresh()->components_checked_at);
        $this->actingAs($actor)->get("/inventory/items/{$case->id}")->assertInertia(fn ($page) => $page->where('item.components_complete', true));

        $this->actingAs($this->userWithPermissions('inventory.view'))
            ->post("/inventory/items/{$case->id}/components/check", ['missing' => [$hammer->id => 0]])->assertForbidden();
    }

    public function test_at_sets_the_missing_parts_count_over_all_sets(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.move');
        $sets = Item::factory()->bulk(10, 'Besteck-Sets')->stockedAt()->create();
        $knife = $sets->components()->create(['position' => 0, 'name' => 'Messer', 'quantity' => 1, 'missing' => 0]);

        $this->actingAs($actor)->post("/inventory/items/{$sets->id}/components/check", ['missing' => [$knife->id => 2]])->assertSessionHasNoErrors();
        $this->assertSame(2, $knife->fresh()->missing);
        $this->actingAs($actor)->post("/inventory/items/{$sets->id}/components/check", ['missing' => [$knife->id => 11]])
            ->assertSessionHasErrors("missing.{$knife->id}");

        $this->actingAs($actor)->post('/inventory/items/'.Item::factory()->create()->id.'/components/check', ['missing' => []])
            ->assertSessionHasErrors('missing');
    }

    public function test_the_public_page_lists_components_without_what_is_missing(): void
    {
        $box = Item::factory()->container()->create(['public_contents' => true]);
        $box->components()->create(['position' => 0, 'name' => 'Deckel', 'quantity' => 1, 'missing' => 1]);
        $sets = Item::factory()->bulk(4, 'Besteck-Sets')->stockedAt($box)->create();
        $sets->components()->create(['position' => 0, 'name' => 'Messer', 'quantity' => 1, 'missing' => 2]);

        $this->get("/s/{$box->number}")->assertInertia(fn ($page) => $page
            ->where('item.components', [['name' => 'Deckel', 'quantity' => 1]])
            ->where('contents.0.components', [['name' => 'Messer', 'quantity' => 1]]));
    }

    public function test_the_box_pdf_lists_the_components_of_the_box_before_its_contents(): void
    {
        $box = Item::factory()->container()->create(['name' => 'Werkzeugkiste']);
        $box->components()->create(['position' => 0, 'name' => 'Deckel', 'quantity' => 1, 'missing' => 0]);
        $case = Item::factory()->at($box)->create(['name' => 'Bohrmaschine']);
        $case->components()->create(['position' => 0, 'name' => 'Akku', 'quantity' => 2, 'missing' => 0]);

        $html = view('pdf.box-contents', [
            'box' => $box->load('components'),
            'rows' => BoxContents::of($box, ['components'])->map(fn (array $entry) => ['item' => $entry['item'], 'quantity' => $entry['quantity'], 'target' => null, 'depth' => 0, 'photo' => null])->all(),
            'withPhotos' => false, 'boxPhoto' => null, 'letter' => false, 'recipient' => [], 'returnLine' => '', 'returnLineSize' => 6.0,
            'addressSize' => 10.0, 'consumableUnits' => [], 'logo' => null, 'qr' => '', 'organization' => 'FSR', 'address' => [], 'contact' => null,
        ])->render();

        $this->assertStringContainsString('Bestandteile der Box', $html);
        $this->assertLessThan(strpos($html, 'Bohrmaschine'), strpos($html, '1 × Deckel'));
        $this->assertStringContainsString('2 × Akku', $html);
        $this->actingAs($this->admin())->get("/inventory/items/{$box->id}/contents.pdf")->assertOk();
        $this->assertInstanceOf(ItemComponent::class, $case->components()->first());
    }
}

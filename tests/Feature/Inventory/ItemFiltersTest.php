<?php

namespace Tests\Feature\Inventory;

use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemUnit;
use App\Models\Location;
use App\Support\Inventory\ItemComponents;
use Tests\TestCase;

/**
 * Filters and sorting of the item list (documentation/INVENTORY.md#liste-filtern-und-sortieren):
 * kind, place, several conditions, stock, photo, components, the number of hits and the sort keys.
 */
class ItemFiltersTest extends TestCase
{
    /**
     * Numbers of the items in the list for a query string.
     *
     * @return list<string>
     */
    private function numbers(string $query): array
    {
        $actor = $this->userWithPermissions('inventory.view');
        $numbers = [];
        $this->actingAs($actor)->get("/inventory/items?grouped=0&{$query}")->assertOk()
            ->assertInertia(function ($page) use (&$numbers) {
                $numbers = array_column($page->toArray()['props']['items']['data'], 'number');
            });

        return $numbers;
    }

    public function test_kind_filters_single_items_bulk_items_and_boxes(): void
    {
        $single = Item::factory()->create();
        $box = Item::factory()->container()->create();
        $bulk = Item::factory()->bulk()->stockedAt()->create();

        $this->assertEqualsCanonicalizing([$single->number], $this->numbers('kind=single'));
        $this->assertEqualsCanonicalizing([$box->number, $bulk->number], $this->numbers('kind=box,bulk'));
        $this->assertCount(3, $this->numbers('kind=unknown'));
    }

    public function test_place_takes_the_rooms_below_the_boxes_there_and_bulk_pieces_there(): void
    {
        $building = Location::factory()->create();
        $room = Location::factory()->in($building)->create();
        $elsewhere = Location::factory()->create();
        $onShelf = Item::factory()->create(['location_id' => $room->id]);
        $box = Item::factory()->container()->create(['location_id' => $room->id]);
        $inBox = Item::factory()->create(['location_id' => null, 'container_id' => $box->id]);
        $pieces = Item::factory()->bulk()->stockedAt($box)->create();
        Item::factory()->create(['location_id' => $elsewhere->id]);

        $this->assertEqualsCanonicalizing([$onShelf->number, $box->number, $inBox->number, $pieces->number], $this->numbers("place={$building->id}"));
    }

    public function test_several_conditions_stock_photo_and_components(): void
    {
        $good = ItemCondition::where('name', 'gut')->value('id');
        $broken = ItemCondition::where('name', 'defekt')->value('id');
        $first = Item::factory()->create(['condition_id' => $good]);
        $second = Item::factory()->create(['condition_id' => $broken]);
        Item::factory()->create(['condition_id' => ItemCondition::where('name', 'gebraucht')->value('id')]);
        $this->assertEqualsCanonicalizing([$first->number, $second->number], $this->numbers("condition={$good},{$broken}"));

        ItemUnit::firstOrCreate(['name' => 'Rollen'], ['is_consumable' => true]);
        $tape = Item::factory()->bulk(5, 'Rollen')->stockedAt()->create();
        $this->assertSame([$tape->number], $this->numbers('stock=consumable'));

        $first->photos()->create(['path' => 'x.jpg', 'position' => 0]);
        $this->assertSame([$first->number], $this->numbers('photo=with'));
        $this->assertNotContains($first->number, $this->numbers('photo=without'));

        ItemComponents::sync($second, [['name' => 'Hammer', 'quantity' => 1]]);
        $this->assertSame([$second->number], $this->numbers('components=has'));
        $this->assertSame([], $this->numbers('components=incomplete'));
        $second->components()->update(['missing' => 1]);
        $this->assertSame([$second->number], $this->numbers('components=incomplete'));
    }

    public function test_the_list_counts_its_hits_and_sorts_by_every_column(): void
    {
        $actor = $this->userWithPermissions('inventory.view');
        $older = Item::factory()->create(['name' => 'Beamer', 'created_at' => now()->subDay()]);
        $newer = Item::factory()->create(['name' => 'Anlage']);

        $this->actingAs($actor)->get('/inventory/items?grouped=0&search=Beamer')->assertInertia(fn ($page) => $page->where('total', 1));
        $this->assertSame([$newer->number, $older->number], $this->numbers('sort=created&direction=desc'));
        $this->assertSame([$older->number, $newer->number], $this->numbers('sort=name&direction=desc'));
        foreach (['number', 'quantity', 'category', 'place', 'condition'] as $sort) {
            $this->assertCount(2, $this->numbers("sort={$sort}&direction=asc"), $sort);
        }
    }
}

<?php

namespace Tests\Feature\Inventory;

use App\Models\Item;
use App\Models\ItemStock;
use App\Models\Location;
use App\Support\Extensions\ItemExtensions;
use App\Support\Extensions\ItemInfoProvider;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Changing an item between single and bulk item, and the reasons offered for retiring.
 */
class KindChangeTest extends TestCase
{
    public function test_a_single_item_becomes_one_piece_at_its_place(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $room = Location::factory()->create();
        $item = Item::factory()->at($room)->create();

        $this->actingAs($actor)->put("/inventory/items/{$item->id}", ['name' => $item->name, 'kind' => 'bulk', 'quantity' => 5, 'unit' => 'Stück'])->assertSessionHasErrors('quantity');
        $this->actingAs($actor)->put("/inventory/items/{$item->id}", ['name' => $item->name, 'kind' => 'bulk', 'quantity' => 1, 'unit' => 'Stück'])->assertSessionHasNoErrors();

        $item->refresh();
        $this->assertTrue($item->isBulk());
        $this->assertSame(1, $item->quantity);
        $this->assertNull($item->location_id);
        $this->assertSame(1, ItemStock::for($item, $room)->quantity);
    }

    public function test_a_bulk_item_becomes_a_single_item_only_with_one_piece(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $room = Location::factory()->create();
        $empty = Item::factory()->bulk(0)->create();
        $this->actingAs($actor)->put("/inventory/items/{$empty->id}", ['name' => $empty->name, 'kind' => 'single'])->assertSessionHasErrors('kind');
        $this->assertTrue($empty->fresh()->isBulk());

        // a place with only a target quantity does not count as a second place
        $last = Item::factory()->bulk(1)->stockedAt($room)->create();
        ItemStock::for($last, null)->fill(['target_quantity' => 5])->save();
        $this->actingAs($actor)->put("/inventory/items/{$last->id}", ['name' => $last->name, 'kind' => 'single'])->assertSessionHasNoErrors();

        $last->refresh();
        $this->assertFalse($last->isBulk());
        $this->assertSame($room->id, $last->location_id);
        $this->assertSame(0, $last->stocks()->count());
    }

    public function test_the_kind_of_a_lent_item_does_not_change(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.edit');
        $item = Item::factory()->at(Location::factory()->create())->create();
        $this->lock($item, 'Ausgegeben an Anna (B-2026-0001).');

        $this->actingAs($actor)->put("/inventory/items/{$item->id}", ['name' => $item->name, 'kind' => 'bulk', 'quantity' => 1, 'unit' => 'Stück'])
            ->assertSessionHasErrors(['kind' => 'Ausgegeben an Anna (B-2026-0001). Die Art lässt sich erst danach ändern.']);
        $this->assertFalse($item->fresh()->isBulk());

        // other changes still work
        $this->actingAs($actor)->put("/inventory/items/{$item->id}", ['name' => 'Neuer Name', 'kind' => 'single'])->assertSessionHasNoErrors();
        $this->assertSame('Neuer Name', $item->fresh()->name);
    }

    public function test_retiring_takes_only_offered_reasons(): void
    {
        $actor = $this->userWithPermissions('inventory.view', 'inventory.retire');
        $item = Item::factory()->create();
        $cables = Item::factory()->bulk(10)->stockedAt()->create();
        $tape = Item::factory()->bulk(10, 'Rollen')->stockedAt()->create();

        $this->actingAs($actor)->post("/inventory/items/{$item->id}/retire", ['reason' => 'merged'])->assertSessionHasErrors('reason');
        $this->actingAs($actor)->post("/inventory/items/{$item->id}/retire", ['reason' => 'consumed'])->assertSessionHasErrors('reason');
        $this->assertFalse($item->fresh()->isRetired());

        // "verbraucht" only for consumables
        $this->actingAs($actor)->post("/inventory/items/{$cables->id}/retire", ['reason' => 'consumed', 'quantity' => 2])->assertSessionHasErrors('reason');
        $this->actingAs($actor)->post("/inventory/items/{$tape->id}/retire", ['reason' => 'consumed', 'quantity' => 2])->assertSessionHasNoErrors();
        $this->assertSame(8, $tape->fresh()->quantity);
    }

    /**
     * Let a module lock the item, like the loan module does for a lent item.
     */
    private function lock(Item $item, string $text): void
    {
        $provider = new class($item->id, $text) implements ItemInfoProvider
        {
            public function __construct(private readonly int $itemId, private readonly string $text) {}

            public function notices(Collection $items, $user): array
            {
                return $items->contains('id', $this->itemId)
                    ? [$this->itemId => [['text' => $this->text, 'badge' => null, 'variant' => 'warning', 'href' => null, 'lock' => true, 'actions' => []]]]
                    : [];
            }

            public function reservations(Item $item): array
            {
                return [];
            }

            public function usedBy(Item $item): ?string
            {
                return null;
            }
        };
        app()->instance($provider::class, $provider);
        app(ItemExtensions::class)->addInfo($provider::class);
    }
}

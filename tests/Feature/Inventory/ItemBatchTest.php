<?php

namespace Tests\Feature\Inventory;

use App\Enums\MovementType;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\Location;
use Tests\TestCase;

/**
 * Actions on the items chosen in the list (App\Http\Controllers\Inventory\ItemBatchController).
 */
class ItemBatchTest extends TestCase
{
    public function test_each_action_needs_its_right(): void
    {
        $item = Item::factory()->create();
        $viewer = $this->userWithPermissions('inventory.view');

        foreach (['duplicate', 'move', 'category', 'condition', 'no-label', 'retire', 'delete'] as $action) {
            $this->actingAs($viewer)->post("/inventory/batch/{$action}", ['ids' => [$item->id]])->assertForbidden();
        }
    }

    public function test_items_move_and_bulk_items_are_skipped(): void
    {
        $from = Location::factory()->create();
        $to = Location::factory()->create(['code' => 'R9']);
        $items = Item::factory()->count(2)->at($from)->create();
        $bulk = Item::factory()->bulk()->stockedAt()->create(['number' => 'BULK-1']);

        $this->actingAs($this->admin())
            ->post('/inventory/batch/move', ['ids' => [...$items->pluck('id'), $bulk->id], 'target_code' => $to->full_code, 'mode' => 'both'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '2 Gegenstände umgelagert.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'BULK-1'));

        foreach ($items as $item) {
            $item->refresh();
            $this->assertSame($to->id, $item->location_id);
            $this->assertSame($to->id, $item->home_location_id);
            $this->assertSame(1, $item->movements()->where('type', MovementType::Move)->count());
        }
    }

    public function test_category_condition_and_label_mark_change_for_all(): void
    {
        $items = Item::factory()->count(3)->create();
        $category = Category::factory()->create();
        $ids = $items->pluck('id')->all();
        $worn = ItemCondition::where('is_defect', false)->where('name', '!=', 'gut')->firstOrFail();

        $this->actingAs($this->admin())->post('/inventory/batch/category', ['ids' => $ids, 'category_id' => $category->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin())->post('/inventory/batch/condition', ['ids' => $ids, 'condition_id' => $worn->id, 'reason' => 'Inventur'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin())->post('/inventory/batch/no-label', ['ids' => $ids, 'no_label' => true])->assertSessionHasNoErrors();

        foreach ($items as $item) {
            $item->refresh();
            $this->assertSame($category->id, $item->category_id);
            $this->assertSame($worn->id, $item->condition_id);
            $this->assertSame('Inventur', $item->conditionChanges()->value('reason'));
            $this->assertTrue($item->no_label);
        }
    }

    public function test_retire_skips_full_boxes_and_delete_keeps_items_with_history(): void
    {
        $box = Item::factory()->container()->create(['number' => 'BOX-1']);
        Item::factory()->at($box)->create();
        $single = Item::factory()->create();

        $this->actingAs($this->admin())
            ->post('/inventory/batch/retire', ['ids' => [$box->id, $single->id], 'reason' => 'defective'])
            ->assertSessionHas('success', '1 Gegenstand ausgemustert.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'BOX-1'));
        $this->assertTrue($single->fresh()->isRetired());
        $this->assertFalse($box->fresh()->isRetired());

        $fresh = Item::factory()->create();
        $moved = Item::factory()->create(['number' => 'MOVED-1']);
        $moved->movements()->create(['type' => MovementType::Move, 'quantity' => 1]);

        $this->actingAs($this->admin())
            ->post('/inventory/batch/delete', ['ids' => [$fresh->id, $moved->id]])
            ->assertSessionHas('success', '1 Gegenstand gelöscht.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'MOVED-1'));
        $this->assertNull(Item::find($fresh->id));
        $this->assertNotNull(Item::find($moved->id));
    }

    public function test_duplicate_copies_every_chosen_item_and_skips_bulk_items(): void
    {
        $lamp = Item::factory()->create(['name' => 'Lampe']);
        $speaker = Item::factory()->create(['name' => 'Box 3']);
        $bulk = Item::factory()->bulk()->stockedAt()->create(['number' => 'BULK-2']);

        $this->actingAs($this->admin())
            ->post('/inventory/batch/duplicate', ['ids' => [$lamp->id, $speaker->id, $bulk->id], 'copies' => 1, 'number_names' => true, 'take' => ['place'], 'with_contents' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '2 Gegenstände wurden angelegt, noch ohne Etikett.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'BULK-2'));

        $this->assertSame('Lampe 1', $lamp->fresh()->name);
        $this->assertTrue(Item::where('name', 'Lampe 2')->exists());
        $this->assertTrue(Item::where('name', 'Box 1')->exists());
    }
}

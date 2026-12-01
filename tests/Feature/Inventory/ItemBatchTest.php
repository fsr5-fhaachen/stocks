<?php

namespace Tests\Feature\Inventory;

use App\Actions\Inventory\RetireItem;
use App\Enums\MovementType;
use App\Enums\RetireReason;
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
        // a number without siblings belongs to the name
        $this->assertSame('Box 3 1', $speaker->fresh()->name);
        $this->assertTrue(Item::where('name', 'Box 3 2')->exists());
    }

    public function test_move_skips_what_is_already_there_and_retired_items(): void
    {
        $room = Location::factory()->create(['code' => 'R1']);
        $there = Item::factory()->at($room)->create(['number' => 'THERE-1']);
        $retired = Item::factory()->create(['number' => 'OLD-1']);
        app(RetireItem::class)->handle($this->admin(), $retired, RetireReason::Defective, null);
        $moving = Item::factory()->create();

        $this->actingAs($this->admin())
            ->post('/inventory/batch/move', ['ids' => [$there->id, $retired->id, $moving->id], 'target_code' => $room->full_code, 'mode' => 'place'])
            ->assertSessionHas('success', '1 Gegenstand umgelagert.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'THERE-1: liegt schon dort') && str_contains($warning, 'OLD-1'));

        $this->actingAs($this->admin())
            ->post('/inventory/batch/move', ['ids' => [$retired->id], 'target_code' => $room->full_code, 'mode' => 'home'])
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'OLD-1: ausgemustert'));
        $this->assertNotSame($room->id, $retired->fresh()->home_location_id);
    }

    public function test_moving_the_home_needs_the_right_to_edit_items(): void
    {
        $room = Location::factory()->create(['code' => 'R2']);
        $item = Item::factory()->create();
        $mover = $this->userWithPermissions('inventory.view', 'inventory.move');

        $this->actingAs($mover)
            ->post('/inventory/batch/move', ['ids' => [$item->id], 'target_code' => $room->full_code, 'mode' => 'home'])
            ->assertSessionHasErrors('mode');
        $this->assertNotSame($room->id, $item->fresh()->home_location_id);
    }

    public function test_the_same_condition_is_skipped_and_not_counted(): void
    {
        $items = Item::factory()->count(2)->create();
        $current = $items[0]->condition;
        $other = ItemCondition::where('is_defect', false)->whereKeyNot($current->id)->firstOrFail();
        $items[1]->forceFill(['condition_id' => $other->id])->save();

        $this->actingAs($this->admin())
            ->post('/inventory/batch/condition', ['ids' => $items->pluck('id')->all(), 'condition_id' => $current->id, 'reason' => 'Inventur'])
            ->assertSessionHas('success', '1 Gegenstand geändert.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, "{$items[0]->number}: hat schon diesen Zustand"));
    }

    public function test_retire_takes_the_contents_before_their_box(): void
    {
        $box = Item::factory()->container()->create(['number' => 'A-BOX']);
        $inside = Item::factory()->at($box)->create(['number' => 'Z-IN']);

        $this->actingAs($this->admin())
            ->post('/inventory/batch/retire', ['ids' => [$box->id, $inside->id], 'reason' => 'defective'])
            ->assertSessionHas('success', '2 Gegenstände ausgemustert.');
        $this->assertTrue($box->fresh()->isRetired());
        $this->assertTrue($inside->fresh()->isRetired());
    }

    public function test_messages_name_the_item_once(): void
    {
        $moved = Item::factory()->create(['number' => 'MOVED-2']);
        $moved->movements()->create(['type' => MovementType::Move, 'quantity' => 1]);

        $this->actingAs($this->admin())
            ->post('/inventory/batch/delete', ['ids' => [$moved->id]])
            ->assertSessionHas('warning', 'Übersprungen: MOVED-2 hat schon eine Geschichte und kann nur ausgemustert werden.');
    }

    public function test_duplicate_copies_contents_of_a_chosen_box_once_and_names_retired_items(): void
    {
        $box = Item::factory()->container()->create(['name' => 'Kiste']);
        $inside = Item::factory()->at($box)->create(['name' => 'Kabeltrommel', 'number' => 'IN-1']);
        $retired = Item::factory()->create(['number' => 'OLD-2']);
        app(RetireItem::class)->handle($this->admin(), $retired, RetireReason::Defective, null);

        $this->actingAs($this->admin())
            ->post('/inventory/batch/duplicate', ['ids' => [$box->id, $inside->id, $retired->id], 'copies' => 1, 'number_names' => false, 'take' => [], 'with_contents' => true])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', '2 Gegenstände wurden angelegt, noch ohne Etikett.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, 'IN-1: kommt mit seiner Box mit') && str_contains($warning, 'OLD-2: ausgemustert'));

        $this->assertSame(2, Item::where('name', 'Kabeltrommel')->count());

        $this->actingAs($this->admin())
            ->post('/inventory/batch/duplicate', ['ids' => [$retired->id], 'copies' => 1, 'take' => []])
            ->assertSessionHasErrors(['ids' => 'Unter den gewählten ist nichts, was sich duplizieren lässt (Mengenartikel und Ausgemustertes gehen nicht).']);
    }

    public function test_duplicate_numbers_several_items_of_one_stem(): void
    {
        $first = Item::factory()->create(['name' => 'Rechner 1']);
        $second = Item::factory()->create(['name' => 'Rechner 2']);

        $this->actingAs($this->admin())
            ->post('/inventory/batch/duplicate', ['ids' => [$first->id, $second->id], 'copies' => 1, 'number_names' => true, 'take' => [], 'with_contents' => true])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Rechner 1', 'Rechner 2', 'Rechner 3', 'Rechner 4'], Item::orderBy('name')->pluck('name')->all());
    }
}

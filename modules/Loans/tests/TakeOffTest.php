<?php

namespace Modules\Loans\Tests;

use App\Actions\Inventory\StockBook;
use App\Enums\RetireReason;
use App\Models\ItemStock;
use App\Models\Location;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Actions\ChangePositions;

/**
 * Bulk positions: the place chosen when adding ("Einpacken" into a loan) and pieces used up or
 * retired before the issue ("Verbraucht", "Ausmustern" in the position list).
 */
class TakeOffTest extends LoansTestCase
{
    public function test_adding_a_bulk_item_keeps_the_place_its_pieces_leave_from(): void
    {
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen']);
        $hall = Location::forceCreate(['type' => 'room', 'code' => 'R2', 'full_code' => 'R2']);
        $this->stock()->transfer($this->admin(), $tape, $this->shelf, $hall, 4);
        $loan = $this->draft();

        $this->actingAs($this->admin())->get("/loans/add-item/{$tape->id}?from=".ItemStock::keyOf($hall))
            ->assertInertia(fn ($page) => $page->where('from', ItemStock::keyOf($hall))->has('item.stocks', 2));
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/positions", ['item_id' => $tape->id, 'quantity' => 3, 'from' => ItemStock::keyOf($hall)])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/positions", ['item_id' => $tape->id, 'quantity' => 1, 'from' => 'L999999'])
            ->assertSessionHasErrors('from');

        $position = $loan->positions()->sole();
        $this->assertSame(3, $position->quantity);
        $this->assertSame(ItemStock::keyOf($hall), $position->source_key);
        // only reserved: the pieces stay at their place
        $this->assertSame(4, ItemStock::for($tape, $hall)->quantity);
    }

    public function test_pieces_used_up_before_the_issue_leave_their_place_and_the_position(): void
    {
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen']);
        $loan = $this->confirmed([[$tape, 6]]);
        $position = $loan->positions()->sole();

        $this->actingAs($this->admin())->post("/loans/{$loan->id}/positions/{$position->id}/take-off", ['quantity' => 2, 'reason' => 'consumed', 'note' => 'Probelauf'])
            ->assertSessionHasNoErrors();
        $this->assertSame(4, $position->refresh()->quantity);
        $this->assertSame(8, $tape->refresh()->quantity);
        $this->assertSame(8, ItemStock::for($tape, $this->shelf)->quantity);
        $this->assertDatabaseHas('item_movements', ['item_id' => $tape->id, 'type' => 'consume', 'quantity' => 2, 'note' => "Aus {$loan->number}. Probelauf"]);

        // more than booked is refused; all of it removes the position
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/positions/{$position->id}/take-off", ['quantity' => 5, 'reason' => 'defective'])->assertSessionHasErrors('quantity');
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/positions/{$position->id}/take-off", ['quantity' => 4, 'reason' => 'defective'])->assertSessionHasNoErrors();
        $this->assertSame(0, $loan->positions()->count());
        $this->assertSame(4, $tape->refresh()->quantity);
    }

    public function test_issued_pieces_and_missing_rights_are_refused(): void
    {
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen']);
        $issued = $this->issued([[$tape, 3]]);
        $row = $issued->positions()->sole();
        $this->actingAs($this->admin())->post("/loans/{$issued->id}/positions/{$row->id}/take-off", ['quantity' => 1, 'reason' => 'consumed'])->assertSessionHasErrors();

        $loan = $this->confirmed([[$tape, 2]], now()->addDays(5), now()->addDays(6));
        $position = $loan->positions()->sole();
        $manager = $this->userWithPermissions('loans.view', 'loans.manage', 'inventory.view', 'inventory.move');
        $this->actingAs($manager)->post("/loans/{$loan->id}/positions/{$position->id}/take-off", ['quantity' => 1, 'reason' => 'defective'])->assertForbidden();
        $this->actingAs($manager)->post("/loans/{$loan->id}/positions/{$position->id}/take-off", ['quantity' => 1, 'reason' => 'consumed'])->assertSessionHasNoErrors();
    }

    public function test_only_consumables_can_be_used_up(): void
    {
        $cable = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Meter']);
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen']);
        $loan = $this->confirmed([[$cable, 4], [$tape, 4]]);
        $cableRow = $loan->positions()->where('item_id', $cable->id)->sole();
        $tapeRow = $loan->positions()->where('item_id', $tape->id)->sole();
        $mover = $this->userWithPermissions('loans.view', 'loans.manage', 'inventory.view', 'inventory.move');

        // the page offers "verbraucht" only for consumables
        $this->actingAs($mover)->get("/loans/{$loan->id}")->assertInertia(fn ($page) => $page
            ->where('positions.0.item.consumable', false)
            ->where('positions.1.item.consumable', true));

        $this->actingAs($mover)->post("/loans/{$loan->id}/positions/{$cableRow->id}/take-off", ['quantity' => 1, 'reason' => 'consumed'])
            ->assertSessionHasErrors('reason');
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/positions/{$cableRow->id}/take-off", ['quantity' => 1, 'reason' => 'consumed'])
            ->assertSessionHasErrors('reason');
        $this->assertSame(4, $cableRow->refresh()->quantity);
        $this->assertSame(10, $cable->refresh()->quantity);
        $this->assertSame(10, ItemStock::for($cable, $this->shelf)->quantity);

        // a consumable only needs inventory.move; retiring a non-consumable still works
        $this->actingAs($mover)->post("/loans/{$loan->id}/positions/{$tapeRow->id}/take-off", ['quantity' => 1, 'reason' => 'consumed'])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $tapeRow->refresh()->quantity);
        $this->assertSame(9, $tape->refresh()->quantity);
        $this->actingAs($mover)->post("/loans/{$loan->id}/positions/{$cableRow->id}/take-off", ['quantity' => 1, 'reason' => 'defective'])
            ->assertForbidden();
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/positions/{$cableRow->id}/take-off", ['quantity' => 1, 'reason' => 'defective'])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $cableRow->refresh()->quantity);
    }

    public function test_a_take_off_sent_twice_removes_the_pieces_once(): void
    {
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen']);
        $loan = $this->confirmed([[$tape, 6]]);
        // both requests loaded the position before either booked
        $first = $loan->positions()->sole();
        $second = $loan->positions()->sole();

        app(ChangePositions::class)->takeOff($this->admin(), $loan, $first, 6, RetireReason::Consumed);
        try {
            app(ChangePositions::class)->takeOff($this->admin(), $loan->fresh(), $second, 6, RetireReason::Consumed);
            $this->fail('The second take-off was not refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame(0, $loan->positions()->count());
        $this->assertSame(4, $tape->refresh()->quantity);
        $this->assertSame(4, ItemStock::for($tape, $this->shelf)->quantity);
    }

    private function stock(): StockBook
    {
        return app(StockBook::class);
    }
}

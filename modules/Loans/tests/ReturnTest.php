<?php

namespace Modules\Loans\Tests;

use App\Enums\MovementType;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\ItemStock;
use Illuminate\Http\UploadedFile;
use Modules\Loans\Enums\DocumentType;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Enums\ReturnState;

/**
 * The return: complete, partial, missing, damaged, counted quantities, consumables, defects.
 */
class ReturnTest extends LoansTestCase
{
    private function signatures(): array
    {
        return ['returner' => 'Erika Muster', 'signatures' => ['returner' => self::SIGNATURE, 'receiver' => self::SIGNATURE]];
    }

    public function test_missing_signatures_get_one_clear_message_per_field(): void
    {
        $item = $this->item();
        $loan = $this->issued([$item]);
        $admin = $this->admin();
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $item->number]);
        $missing = [
            'signatures.returner' => 'Hier fehlt die Unterschrift der Person, die zurückgibt.',
            'signatures.receiver' => 'Hier fehlt deine Unterschrift.',
        ];

        // the return and the acceptance without a check read the same
        foreach (['complete', 'unchecked'] as $action) {
            $this->actingAs($admin)->post("/loans/{$loan->id}/return/{$action}", ['returner' => 'Erika Muster', 'on_paper' => false])->assertSessionHasErrors($missing);
            $this->actingAs($admin)->post("/loans/{$loan->id}/return/{$action}", ['returner' => 'Erika Muster', 'signatures' => ['returner' => self::SIGNATURE, 'receiver' => 'data:image/png;base64,bm90IGEgcG5n']])
                ->assertSessionHasErrors(['signatures.receiver' => 'Die Unterschrift ließ sich nicht lesen. Bitte noch einmal unterschreiben.'])
                ->assertSessionDoesntHaveErrors(['signatures.returner']);
        }

        $this->assertSame(LoanStatus::Issued, $loan->refresh()->status);
    }

    public function test_a_complete_return_closes_the_loan_with_a_receipt(): void
    {
        $item = $this->item();
        $loan = $this->issued([$item]);
        $admin = $this->admin();

        $this->actingAs($admin)->get("/loans/{$loan->id}/return")->assertOk()->assertInertia(fn ($page) => $page->component('Loans::Loans/Return', false)->has('rows', 1));
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $item->number])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertSame(LoanStatus::Closed, $loan->status);
        $receipt = $loan->documents()->where('type', DocumentType::ReturnReceipt)->firstOrFail();
        $this->assertSame('zurück', $receipt->snapshot['rows'][0]['state']);
        $this->assertSame(MovementType::Return, $item->refresh()->movements()->first()->type);
        $this->actingAs($admin)->get("/loans/{$loan->id}/documents/{$receipt->id}")->assertOk();
        // back, not locked any more, waits to be put back
        $this->actingAs($admin)->getJson("/inventory/lookup?code={$item->number}")->assertJsonPath('notices.0.text', fn ($text) => str_contains($text, 'noch nicht eingeräumt'));
    }

    public function test_a_partial_return_keeps_the_loan_issued_and_each_part_gets_a_receipt(): void
    {
        $first = $this->item();
        $second = $this->item();
        $loan = $this->issued([$first, $second]);
        $admin = $this->admin();

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $first->number]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();
        $this->assertSame(LoanStatus::Issued, $loan->refresh()->status);

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $first->number])->assertSessionHasErrors('code');
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $second->number]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures());

        $this->assertSame(LoanStatus::Closed, $loan->refresh()->status);
        $this->assertSame(2, $loan->documents()->where('type', DocumentType::ReturnReceipt)->count());
        $this->assertSame(8, $loan->signatures()->count());
    }

    public function test_missing_and_damaged_items_close_with_defects(): void
    {
        $lost = $this->item();
        $broken = $this->item();
        $loan = $this->issued([$lost, $broken]);
        $admin = $this->admin();
        $rows = $loan->positions()->get()->keyBy('item_id');

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$rows[$lost->id]->id}/defect", ['state' => 'missing', 'note' => 'nicht auffindbar'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$rows[$broken->id]->id}/defect", ['state' => 'damaged', 'note' => 'Linse gesprungen'])->assertSessionHasErrors('condition_id');
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$rows[$broken->id]->id}/defect", [
            'state' => 'damaged', 'note' => 'Linse gesprungen', 'condition_id' => $this->conditionId('defekt'), 'photos' => [UploadedFile::fake()->image('schaden.jpg')],
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertSame(LoanStatus::ClosedWithDefects, $loan->status);
        $change = $broken->refresh()->conditionChanges()->first();
        $this->assertSame('defekt', $broken->condition->name);
        $this->assertSame($loan->id, $change->loan_id);
        $this->assertSame(1, $change->photos()->count());
        $this->assertNull($lost->refresh()->location_id);
        $this->actingAs($admin)->getJson('/loans/stats')->assertJsonPath('defects', 1);

        $this->actingAs($this->userWithPermissions('loans.view', 'loans.issue'))->post("/loans/{$loan->id}/close-defects", ['note' => 'Ersatz bezahlt'])->assertForbidden();
        $this->actingAs($admin)->post("/loans/{$loan->id}/close-defects", ['note' => 'Ersatz bezahlt'])->assertSessionHasNoErrors();
        $this->assertNotNull($loan->refresh()->defects_closed_at);
        $this->actingAs($admin)->getJson('/loans/stats')->assertJsonPath('defects', 0);
    }

    public function test_dirty_items_get_an_entry_with_photos_without_a_new_condition(): void
    {
        $item = $this->item();
        $loan = $this->issued([$item]);
        $row = $loan->positions()->first();

        $this->actingAs($this->admin())->post("/loans/{$loan->id}/return/rows/{$row->id}/defect", ['state' => 'dirty', 'note' => 'klebrig', 'photos' => [UploadedFile::fake()->image('dreck.jpg')]])->assertSessionHasNoErrors();

        $change = $item->refresh()->conditionChanges()->first();
        $this->assertSame($change->from_condition, $change->to_condition);
        $this->assertSame(ReturnState::Dirty, $row->refresh()->return_state);
    }

    public function test_counted_quantities_book_consumables_out_and_report_missing_parts(): void
    {
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen', 'name' => 'Gaffa']);
        $cables = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Stück', 'name' => 'XLR']);
        $loan = $this->issued([[$tape, 6], [$cables, 6]]);
        $rows = $loan->positions()->get()->keyBy('item_id');
        $admin = $this->admin();

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $rows[$tape->id]->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $rows[$cables->id]->id, 'quantity' => 5]);
        $this->assertSame(ReturnState::Missing, $rows[$cables->id]->refresh()->return_state);
        $this->assertNull($rows[$tape->id]->refresh()->return_state);
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();

        // 4 rolls used up: off the stock of the item itself
        $this->assertSame(6, $tape->refresh()->quantity);
        $this->assertSame(4, $tape->movements()->where('type', MovementType::Consume)->sole()->quantity);
        $this->assertSame(LoanStatus::ClosedWithDefects, $loan->refresh()->status);
        $receipt = $loan->documents()->where('type', DocumentType::ReturnReceipt)->firstOrFail();
        $this->assertTrue($receipt->snapshot['rows'][0]['manual']);

        // 1 cable is missing: counted on the row, the item keeps its stock; the 5 that came back
        // wait to be put away, the shelf keeps the 4 that stayed
        $this->assertSame(1, $rows[$cables->id]->refresh()->missing_quantity);
        $this->assertSame(5, $rows[$cables->id]->returned_quantity);
        $this->assertSame(10, $cables->refresh()->quantity);
        $this->assertSame(4, ItemStock::for($cables, $this->shelf)->quantity);
    }

    public function test_consumables_count_used_up_pieces_on_their_own_and_the_rest_is_missing(): void
    {
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen', 'name' => 'Gaffa']);
        $loan = $this->issued([[$tape, 6]]);
        $row = $loan->positions()->sole();
        $admin = $this->admin();

        // more used up than did not come back is refused
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id, 'quantity' => 2, 'consumed' => 5])->assertSessionHasErrors('consumed');
        // 2 back, 3 used up: 1 is missing
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id, 'quantity' => 2, 'consumed' => 3])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(3, $row->consumed_quantity);
        $this->assertSame(ReturnState::Missing, $row->return_state);
        $this->assertSame('1 Rollen fehlen.', $row->return_note);
        $this->actingAs($admin)->get("/loans/{$loan->id}/return")->assertInertia(fn ($page) => $page->where('rows.0.consumed_quantity', 3));

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();
        $this->assertSame(7, $tape->refresh()->quantity);
        $this->assertSame(3, $tape->movements()->where('type', MovementType::Consume)->sole()->quantity);
        $this->assertSame(1, $row->refresh()->missing_quantity);
        $this->actingAs($admin)->get("/loans/{$loan->id}")->assertInertia(fn ($page) => $page->where('positions.0.consumed_quantity', 3));
        $receipt = $loan->documents()->where('type', DocumentType::ReturnReceipt)->firstOrFail();
        $this->assertSame(3, $receipt->snapshot['rows'][0]['consumed']);
    }

    public function test_a_defect_on_a_bulk_row_keeps_the_count(): void
    {
        $cables = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Stück']);
        $loan = $this->issued([[$cables, 6]]);
        $row = $loan->positions()->firstOrFail();

        $this->actingAs($this->admin())->post("/loans/{$loan->id}/return/rows/{$row->id}/defect", ['state' => 'dirty', 'note' => 'staubig', 'quantity' => 4])->assertSessionHasNoErrors();
        $this->assertSame(4, $row->refresh()->returned_quantity);
        $this->assertSame('staubig 2 Stück fehlen.', $row->return_note);
    }

    public function test_a_ticked_box_takes_its_contents_along_and_a_complete_box_ticks_itself(): void
    {
        $box = $this->item(['is_container' => true]);
        $first = $this->item(['location_id' => null, 'container_id' => $box->id]);
        $second = $this->item(['location_id' => null, 'container_id' => $box->id]);
        $loan = $this->issued([$box]);
        $admin = $this->admin();

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $box->number])->assertSessionHasNoErrors();
        $this->assertSame(3, $loan->loanItems()->whereNotNull('return_checked_at')->count());

        // taking one row back opens the box again
        $row = $loan->loanItems()->where('item_id', $first->id)->first();
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$row->id}/reset");
        $this->assertNull($loan->positions()->first()->return_checked_at);

        // ticking the last open row ticks the box
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $first->number]);
        $this->assertNotNull($loan->positions()->first()->return_checked_at);
        unset($second);
    }

    public function test_a_ticked_box_takes_the_counts_of_its_contents_and_a_count_can_be_changed(): void
    {
        $box = $this->item(['is_container' => true]);
        $cables = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Stück', 'location_id' => null, 'container_id' => $box->id]);
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 4, 'unit' => 'Rollen', 'location_id' => null, 'container_id' => $box->id]);
        $loan = $this->issued([$box]);
        $rows = $loan->loanItems()->whereNotNull('parent_id')->get()->keyBy('item_id');
        $admin = $this->admin();

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $box->number, 'quantities' => [$rows[$cables->id]->id => 7]])->assertSessionHasNoErrors();
        $this->assertSame(7, $rows[$cables->id]->refresh()->returned_quantity);
        $this->assertSame(ReturnState::Missing, $rows[$cables->id]->return_state);
        // without a count the full quantity
        $this->assertSame(4, $rows[$tape->id]->refresh()->returned_quantity);

        // counting again on the ticked row: all there after all
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $rows[$cables->id]->id, 'quantity' => 10])->assertSessionHasNoErrors();
        $this->assertSame(10, $rows[$cables->id]->refresh()->returned_quantity);
        $this->assertNull($rows[$cables->id]->return_state);

        // a wrong count in the box leaves everything open
        $second = $this->item(['is_container' => true]);
        $content = $this->item(['kind' => 'bulk', 'quantity' => 3, 'unit' => 'Stück', 'location_id' => null, 'container_id' => $second->id]);
        $other = $this->issued([$second]);
        $row = $other->loanItems()->where('item_id', $content->id)->firstOrFail();
        $this->actingAs($admin)->post("/loans/{$other->id}/return/check", ['code' => $second->number, 'quantities' => [$row->id => 9]])->assertSessionHasErrors('quantity');
        $this->assertSame(0, $other->loanItems()->whereNotNull('return_checked_at')->count());
    }

    public function test_a_ticked_box_takes_the_used_up_pieces_of_its_consumables(): void
    {
        $box = $this->item(['is_container' => true]);
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen', 'name' => 'Gaffa', 'location_id' => null, 'container_id' => $box->id]);
        $loan = $this->issued([$box]);
        $row = $loan->loanItems()->where('item_id', $tape->id)->firstOrFail();
        $admin = $this->admin();

        // more used up than did not come back is refused, nothing is ticked
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $box->number, 'quantities' => [$row->id => 6], 'consumed_quantities' => [$row->id => 5]])->assertSessionHasErrors('consumed');
        $this->assertSame(0, $loan->loanItems()->whereNotNull('return_checked_at')->count());

        // 6 back, none used up: 4 are missing, not consumed
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $box->number, 'quantities' => [$row->id => 6], 'consumed_quantities' => [$row->id => 0]])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(6, $row->returned_quantity);
        $this->assertSame(0, $row->consumed_quantity);
        $this->assertSame(ReturnState::Missing, $row->return_state);

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();
        $this->assertSame(4, $row->refresh()->missing_quantity);
        $this->assertSame(10, $tape->refresh()->quantity);
        $this->assertFalse($tape->movements()->where('type', MovementType::Consume)->exists());
    }

    public function test_a_ticked_box_books_the_used_up_pieces_of_its_consumables(): void
    {
        $box = $this->item(['is_container' => true]);
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen', 'name' => 'Gaffa', 'location_id' => null, 'container_id' => $box->id]);
        $loan = $this->issued([$box]);
        $row = $loan->loanItems()->where('item_id', $tape->id)->firstOrFail();
        $admin = $this->admin();

        // 6 back, 4 used up: nothing missing
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['code' => $box->number, 'quantities' => [$row->id => 6], 'consumed_quantities' => [$row->id => 4]])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(4, $row->consumed_quantity);
        $this->assertNull($row->return_state);

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();
        $this->assertNull($row->refresh()->missing_quantity);
        $this->assertSame(6, $tape->refresh()->quantity);
        $this->assertSame(4, $tape->movements()->where('type', MovementType::Consume)->sole()->quantity);
        $this->assertSame(LoanStatus::Closed, $loan->refresh()->status);
    }

    public function test_an_explicit_count_of_zero_books_nothing_back(): void
    {
        $cables = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Stück']);
        $loan = $this->issued([[$cables, 6]]);
        $row = $loan->positions()->sole();
        $admin = $this->admin();

        // an emptied field is sent as 0: nothing back, unlike no count at all (all back)
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id, 'quantity' => 0])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame(0, $row->returned_quantity);
        $this->assertSame(ReturnState::Missing, $row->return_state);

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/complete", $this->signatures())->assertSessionHasNoErrors();
        $this->assertSame(6, $row->refresh()->missing_quantity);
        $this->assertSame(10, $cables->refresh()->quantity);
    }

    public function test_the_scan_tab_offers_the_return(): void
    {
        $item = $this->item();
        $loan = $this->issued([$item]);

        $this->actingAs($this->admin())->getJson("/inventory/lookup?code={$item->number}")
            ->assertJsonPath('notices.0.actions.0.href', "/loans/{$loan->id}/return");
    }

    public function test_conditions_of_the_damage_list_come_from_the_settings(): void
    {
        $loan = $this->issued([$this->item()]);

        $this->actingAs($this->admin())->get("/loans/{$loan->id}/return")->assertInertia(fn ($page) => $page->has('conditions', ItemCondition::count()));
    }
}

<?php

namespace Modules\Loans\Tests;

use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Models\Loan;
use Modules\Loans\Support\LoanPage;

/**
 * Positions changed afterwards: in the form of the loan, and after the issue as rest that leaves
 * with the next issue. Every change is in the audit log of the loan.
 */
class EditPositionsTest extends LoansTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function signatures(): array
    {
        return ['signatures' => ['responsible' => self::SIGNATURE, 'issuer' => self::SIGNATURE]];
    }

    public function test_the_form_of_a_loan_shows_its_positions_and_the_picker_stays_there(): void
    {
        $item = $this->item();
        $loan = $this->draft([$item]);
        $admin = $this->admin();

        $this->actingAs($admin)->get("/loans/{$loan->id}/edit")->assertInertia(fn ($page) => $page
            ->component('Loans::Loans/Form', false)
            ->where('summary.status', 'draft')
            ->where('positions.0.item.id', $item->id)
            ->has('takeOffReasons'));

        // added from the form: back to the form, not to the page of the loan
        $other = $this->item();
        $this->from("/loans/{$loan->id}/edit")->post("/loans/{$loan->id}/positions", ['item_id' => $other->id, 'stay' => true])
            ->assertRedirect("/loans/{$loan->id}/edit");
        $this->post("/loans/{$loan->id}/positions", ['item_id' => $this->item()->id])->assertRedirect("/loans/{$loan->id}");
        $this->assertSame(3, $loan->positions()->count());
    }

    public function test_an_issued_loan_takes_more_as_rest_that_leaves_with_the_next_issue(): void
    {
        $loan = $this->issued([$this->item()]);
        $more = $this->item(['name' => 'Verlängerungskabel']);
        $admin = $this->admin();
        $this->enableModelAuditing();

        $this->actingAs($admin)->post("/loans/{$loan->id}/positions", ['item_id' => $more->id, 'stay' => true])->assertSessionHasNoErrors();
        $rest = $loan->positions()->where('item_id', $more->id)->sole();
        $this->assertNull($rest->issued_at);
        $this->assertNotNull($more->refresh()->location_id, 'it stays at its place until it leaves');
        $this->get("/loans/{$loan->id}")->assertInertia(fn ($page) => $page->where('hasRest', true)
            ->where('positions', fn ($positions) => collect($positions)->firstWhere('id', $rest->id)['check'] !== null));
        $this->assertDatabaseHas('audits', ['auditable_type' => Loan::class, 'auditable_id' => $loan->id, 'event' => 'updated', 'new_values' => json_encode(['positions' => "{$more->number} Verlängerungskabel (Rest)"])]);

        // the borrower sees it coming
        $this->get(LoanPage::url($loan))->assertInertia(fn ($page) => $page->where('rows', fn ($rows) => collect($rows)->contains(fn ($row) => $row['number'] === $more->number && ($row['pending'] ?? false))));

        // "Nachausgabe" with a material list of its own
        $this->get("/loans/{$loan->id}/issue")->assertInertia(fn ($page) => $page->where('loan.supplement', true)->has('rows', 1));
        $this->post("/loans/{$loan->id}/issue/check", ['code' => $more->number])->assertSessionHasNoErrors();
        $this->post("/loans/{$loan->id}/issue/complete", $this->signatures())->assertSessionHasNoErrors();
        $this->assertNotNull($rest->refresh()->issued_at);
        $this->assertNull($more->refresh()->location_id);
        $this->assertSame(2, $loan->documents()->where('type', 'list')->count());
    }

    public function test_more_pieces_of_an_issued_bulk_item_become_a_rest_of_their_own(): void
    {
        $cups = $this->item(['kind' => 'bulk', 'quantity' => 50, 'unit' => 'Stück']);
        $loan = $this->issued([[$cups, 10]]);
        $admin = $this->admin();

        $this->actingAs($admin)->post("/loans/{$loan->id}/positions", ['item_id' => $cups->id, 'quantity' => 5])->assertSessionHasNoErrors();
        $this->post("/loans/{$loan->id}/positions", ['item_id' => $cups->id, 'quantity' => 3])->assertSessionHasNoErrors();

        $this->assertSame([10, 8], $loan->positions()->where('item_id', $cups->id)->orderBy('id')->pluck('quantity')->all());
        $issued = $loan->positions()->whereNotNull('issued_at')->sole();
        $rest = $loan->positions()->whereNull('issued_at')->sole();

        // what is out only gets less by the return; the rest changes freely
        $this->put("/loans/{$loan->id}/positions/{$issued->id}", ['quantity' => 4])->assertSessionHasErrors('item');
        $this->delete("/loans/{$loan->id}/positions/{$issued->id}")->assertSessionHasErrors('item');
        $this->put("/loans/{$loan->id}/positions/{$rest->id}", ['quantity' => 6])->assertSessionHasNoErrors();
        $this->assertSame(6, $rest->refresh()->quantity);
        // more than is free from now on is refused
        $this->put("/loans/{$loan->id}/positions/{$rest->id}", ['quantity' => 41])->assertSessionHasErrors('item');
    }

    public function test_removing_the_last_rest_of_a_loan_that_is_back_closes_it(): void
    {
        $item = $this->item();
        $loan = $this->issued([$item]);
        $admin = $this->admin();
        $this->actingAs($admin)->post("/loans/{$loan->id}/positions", ['item_id' => $this->item()->id])->assertSessionHasNoErrors();

        $this->post("/loans/{$loan->id}/return/check", ['code' => $item->number])->assertSessionHasNoErrors();
        $this->post("/loans/{$loan->id}/return/complete", ['returner' => 'Erika Muster', 'signatures' => ['returner' => self::SIGNATURE, 'receiver' => self::SIGNATURE]])->assertSessionHasNoErrors();
        $this->assertSame(LoanStatus::Issued, $loan->refresh()->status, 'the rest keeps it open');

        $rest = $loan->positions()->whereNull('issued_at')->sole();
        $this->delete("/loans/{$loan->id}/positions/{$rest->id}")->assertSessionHasNoErrors();
        $this->assertNotSame(LoanStatus::Issued, $loan->refresh()->status);
    }

    public function test_using_up_the_last_rest_of_a_loan_that_is_back_closes_it(): void
    {
        $item = $this->item();
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen', 'name' => 'Gaffa-Tape']);
        $loan = $this->issued([$item]);
        $admin = $this->admin();
        $this->actingAs($admin)->post("/loans/{$loan->id}/positions", ['item_id' => $tape->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post("/loans/{$loan->id}/return/check", ['code' => $item->number]);
        $this->post("/loans/{$loan->id}/return/complete", ['returner' => 'Erika Muster', 'signatures' => ['returner' => self::SIGNATURE, 'receiver' => self::SIGNATURE]])->assertSessionHasNoErrors();

        $rest = $loan->positions()->whereNull('issued_at')->sole();
        $this->post("/loans/{$loan->id}/positions/{$rest->id}/take-off", ['quantity' => 2, 'reason' => 'consumed'])->assertSessionHasNoErrors();
        $this->assertNotSame(LoanStatus::Issued, $loan->refresh()->status);
        $this->assertSame(8, $tape->refresh()->quantity);
    }

    public function test_an_issued_loan_takes_nothing_after_its_return_time_or_what_is_not_free(): void
    {
        $item = $this->item();
        $busy = $this->item();
        $loan = $this->issued([$item], now()->subHour(), now()->addDays(2));
        $this->confirmed([$busy], now()->addDay(), now()->addDays(3));
        $admin = $this->admin();

        $this->actingAs($admin)->post("/loans/{$loan->id}/positions", ['item_id' => $busy->id])->assertSessionHasErrors('item');

        $rest = $this->item();
        $this->post("/loans/{$loan->id}/positions", ['item_id' => $rest->id])->assertSessionHasNoErrors();

        $this->travel(3)->days();
        $this->post("/loans/{$loan->id}/positions", ['item_id' => $this->item()->id])->assertSessionHasErrors(['item' => 'Der Rückgabetermin ist vorbei. Verlängere erst die Buchung.']);
        // removing reserves nothing: the rest still goes
        $this->delete("/loans/{$loan->id}/positions/{$loan->positions()->where('item_id', $rest->id)->value('id')}")->assertSessionHasNoErrors();
        $this->assertSame(1, $loan->positions()->count());
    }

    public function test_changes_of_positions_are_in_the_audit_log(): void
    {
        $cups = $this->item(['kind' => 'bulk', 'quantity' => 50, 'unit' => 'Stück', 'name' => 'Becher']);
        $loan = $this->draft([[$cups, 10]]);
        $position = $loan->positions()->sole();
        $this->enableModelAuditing();

        $this->actingAs($this->admin())->put("/loans/{$loan->id}/positions/{$position->id}", ['quantity' => 12])->assertSessionHasNoErrors();
        $this->delete("/loans/{$loan->id}/positions/{$position->id}")->assertSessionHasNoErrors();

        $this->assertDatabaseHas('audits', ['auditable_id' => $loan->id, 'old_values' => json_encode(['positions' => "{$cups->number} Becher, 10 Stück"]), 'new_values' => json_encode(['positions' => "{$cups->number} Becher, 12 Stück"])]);
        $this->assertDatabaseHas('audits', ['auditable_id' => $loan->id, 'old_values' => json_encode(['positions' => "{$cups->number} Becher, 12 Stück"]), 'new_values' => json_encode(['positions' => null])]);
    }
}

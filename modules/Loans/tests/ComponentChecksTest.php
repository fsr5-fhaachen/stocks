<?php

namespace Modules\Loans\Tests;

use App\Models\Item;
use App\Models\ItemUnit;
use App\Support\Inventory\ItemComponents;
use Modules\Loans\Actions\IssueLoan;
use Modules\Loans\Enums\DocumentType;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Enums\ReturnState;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanComponentCheck;
use Modules\Loans\Models\LoanItem;
use Modules\Loans\Support\LoanPageData;

/**
 * Components ("Bestandteile") at the issue and the return: ticked one by one at single items and
 * boxes, "Es fehlen" at sets, documents and the borrower page.
 */
class ComponentChecksTest extends LoansTestCase
{
    private function toolCase(): Item
    {
        $case = $this->item(['name' => 'Werkzeugkoffer']);
        ItemComponents::sync($case, [['name' => 'Hammer', 'quantity' => 1], ['name' => 'Schraubendreher', 'quantity' => 6]]);

        return $case->refresh();
    }

    private function cutlery(int $sets = 4): Item
    {
        ItemUnit::firstOrCreate(['name' => 'Besteck-Sets'], ['has_components' => true]);
        $item = $this->item(['kind' => 'bulk', 'quantity' => $sets, 'unit' => 'Besteck-Sets', 'name' => 'Besteck']);
        ItemComponents::sync($item, [['name' => 'Messer', 'quantity' => 6], ['name' => 'Gabel', 'quantity' => 6]]);

        return $item->refresh();
    }

    /**
     * @return array<string, int>
     */
    private function componentIds(Item $item): array
    {
        return $item->components()->pluck('id', 'name')->all();
    }

    private function sign(Loan $loan): void
    {
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/issue/complete", ['signatures' => ['responsible' => self::SIGNATURE, 'issuer' => self::SIGNATURE]])->assertSessionHasNoErrors();
    }

    private function returnSigned(Loan $loan): void
    {
        $this->actingAs($this->admin())->post("/loans/{$loan->id}/return/complete", ['returner' => 'Erika Muster', 'signatures' => ['returner' => self::SIGNATURE, 'receiver' => self::SIGNATURE]])->assertSessionHasNoErrors();
    }

    public function test_components_ticked_at_the_issue_leave_complete(): void
    {
        $case = $this->toolCase();
        $ids = $this->componentIds($case);
        $loan = $this->confirmed([$case]);
        $admin = $this->admin();
        $row = $loan->positions()->firstOrFail();

        $this->actingAs($admin)->get("/loans/{$loan->id}/issue")->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.0.components.set', false)->has('rows.0.components.list', 2)->where('rows.0.components.list.0.missing', null));
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/check", ['row_id' => $row->id]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0, $ids['Schraubendreher'] => 0]])->assertSessionHasNoErrors();
        $this->sign($loan);

        $this->assertSame(0, (int) $case->components()->sum('missing'));
        $this->assertNotNull($case->refresh()->components_checked_at);
        $list = $loan->documents()->where('type', DocumentType::MaterialList)->firstOrFail();
        $this->assertSame(['Hammer', 'Schraubendreher'], array_column($list->snapshot['positions'][0]['components'], 'name'));
        $this->assertNull($list->snapshot['positions'][0]['note']);
        $this->actingAs($admin)->get("/loans/{$loan->id}/documents/{$list->id}")->assertOk();
    }

    public function test_the_loan_page_and_the_borrower_page_show_the_components_before_the_issue(): void
    {
        $case = $this->toolCase();
        $draft = $this->draft([$case]);

        $this->actingAs($this->admin())->get("/loans/{$draft->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('contents.0.components.0.name', 'Hammer')->where('contents.0.set', false));

        $loan = $this->confirmed([$this->toolCase()]);
        $rows = app(LoanPageData::class)->rows($loan);
        $this->assertNull($rows[0]['id']);
        $this->assertSame([['name' => 'Hammer', 'quantity' => 1], ['name' => 'Schraubendreher', 'quantity' => 6]], $rows[0]['components']);
    }

    public function test_the_borrower_page_shows_defects_noted_at_the_issue_also_inside_a_box(): void
    {
        $box = $this->item(['name' => 'Kiste', 'is_container' => true]);
        $inside = $this->item(['name' => 'Kabel', 'location_id' => null, 'container_id' => $box->id]);
        $loan = $this->confirmed([$box]);
        $admin = $this->admin();
        app(IssueLoan::class)->prepare($loan);
        $child = LoanItem::where('loan_id', $loan->id)->where('item_id', $inside->id)->firstOrFail();

        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/check", ['code' => $box->number]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$child->id}/defect", ['state' => 'dirty', 'note' => 'Bierflecken'])->assertSessionHasNoErrors();
        $this->sign($loan);

        $rows = collect(app(LoanPageData::class)->rows($loan->refresh()))->keyBy('number');
        $this->assertSame('verschmutzt: Bierflecken', $rows[$inside->number]['issue_defect']);
        $this->assertNull($rows[$box->number]['issue_defect']);
    }

    public function test_components_not_ticked_at_the_issue_leave_as_missing(): void
    {
        $case = $this->toolCase();
        $ids = $this->componentIds($case);
        $loan = $this->confirmed([$case]);
        $admin = $this->admin();
        $row = $loan->positions()->firstOrFail();

        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/check", ['row_id' => $row->id]);
        // two screwdrivers missing, the hammer not ticked at all
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Schraubendreher'] => 2]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Schraubendreher'] => 7]])->assertSessionHasErrors('components');
        $this->sign($loan);

        $missing = $case->components()->pluck('missing', 'name')->all();
        $this->assertSame(['Hammer' => 1, 'Schraubendreher' => 2], $missing);
        $this->assertNull($case->refresh()->components_checked_at);
        $list = $loan->documents()->where('type', DocumentType::MaterialList)->firstOrFail();
        $this->assertStringContainsString('Unvollständig ausgegeben, es fehlt: 1 × Hammer, 2 von 6 × Schraubendreher', $list->snapshot['positions'][0]['note']);
        $this->assertSame(['1 × Hammer', '2 von 6 × Schraubendreher'], app(LoanPageData::class)->rows($loan->refresh())[0]['incomplete']);
    }

    public function test_something_missing_at_the_return_makes_the_row_incomplete(): void
    {
        $case = $this->toolCase();
        $ids = $this->componentIds($case);
        $loan = $this->confirmed([$case]);
        $admin = $this->admin();
        $row = $loan->positions()->firstOrFail();
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/check", ['row_id' => $row->id]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0, $ids['Schraubendreher'] => 1]]);
        $this->sign($loan);

        $this->actingAs($admin)->get("/loans/{$loan->id}/return")->assertOk()
            ->assertInertia(fn ($page) => $page->where('rows.0.components.list.1.before', 1));
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id]);
        // the hammer is gone now, the screwdriver missing at the issue does not count again
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 1, $ids['Schraubendreher'] => 1]])->assertSessionHasNoErrors();
        $this->returnSigned($loan);

        $row->refresh();
        $this->assertSame(ReturnState::Incomplete, $row->return_state);
        $this->assertSame('Es fehlen 1 × Hammer.', $row->return_note);
        $this->assertSame(LoanStatus::ClosedWithDefects, $loan->refresh()->status);
        $this->assertSame(['Hammer' => 1, 'Schraubendreher' => 1], $case->components()->pluck('missing', 'name')->all());
        // the material list of the loan page shows what was missing at the issue and at the return
        $this->actingAs($admin)->get("/loans/{$loan->id}")->assertInertia(fn ($page) => $page
            ->where('contents.0.returned', 'unvollständig: Es fehlen 1 × Hammer.')
            ->where('contents.0.note', 'Unvollständig ausgegeben, es fehlt: 1 von 6 × Schraubendreher'));
        $receipt = $loan->documents()->where('type', DocumentType::ReturnReceipt)->firstOrFail();
        $this->assertSame('unvollständig', mb_strtolower($receipt->snapshot['rows'][0]['state']));
        $this->assertSame(['1 × Hammer', '1 von 6 × Schraubendreher'], $receipt->snapshot['rows'][0]['components']);
        $this->assertStringContainsString('fehlte schon bei der Ausgabe: 1 von 6 × Schraubendreher', $receipt->snapshot['rows'][0]['note']);
        $this->actingAs($admin)->get("/loans/{$loan->id}/documents/{$receipt->id}")->assertOk();
    }

    public function test_a_complete_return_checks_the_item_complete(): void
    {
        $case = $this->toolCase();
        $ids = $this->componentIds($case);
        $loan = $this->confirmed([$case]);
        $admin = $this->admin();
        $row = $loan->positions()->firstOrFail();
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/check", ['row_id' => $row->id]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0, $ids['Schraubendreher'] => 0]]);
        $this->sign($loan);

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0, $ids['Schraubendreher'] => 0]]);
        $this->returnSigned($loan);

        $this->assertSame(LoanStatus::Closed, $loan->refresh()->status);
        $this->assertNull($row->refresh()->return_state);
        $this->assertNotNull($case->refresh()->components_checked_at);
    }

    public function test_the_inspection_settles_the_components(): void
    {
        $case = $this->toolCase();
        $loan = $this->issued([$case]);
        $admin = $this->admin();
        $row = $loan->positions()->firstOrFail();
        $ids = $this->componentIds($case);
        // issued without ticks: everything left as missing
        $this->assertSame(['Hammer' => 1, 'Schraubendreher' => 6], $case->components()->pluck('missing', 'name')->all());

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/unchecked", ['returner' => 'Erika Muster', 'signatures' => ['returner' => self::SIGNATURE, 'receiver' => self::SIGNATURE]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/loans/{$loan->id}/inspect/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0, $ids['Schraubendreher'] => 0]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/loans/{$loan->id}/inspect/check", ['row_id' => $row->id]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/inspect/complete")->assertSessionHasNoErrors();

        $this->assertSame(LoanStatus::Closed, $loan->refresh()->status);
        $this->assertSame(0, (int) $case->components()->sum('missing'));
        $this->assertNotNull($case->refresh()->components_checked_at);
    }

    public function test_sets_are_counted_only_at_the_return(): void
    {
        $sets = $this->cutlery();
        $ids = $this->componentIds($sets);
        $loan = $this->confirmed([[$sets, 2]]);
        $admin = $this->admin();
        $row = $loan->positions()->firstOrFail();

        $this->actingAs($admin)->get("/loans/{$loan->id}/issue")->assertOk()->assertInertia(fn ($page) => $page->where('rows.0.components.set', true));
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Messer'] => 1]])->assertSessionHasErrors('components');
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/check", ['row_id' => $row->id, 'quantity' => 2]);
        $this->sign($loan);
        $this->assertSame(0, (int) $sets->components()->sum('missing'));

        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id, 'quantity' => 2]);
        // 2 sets: at most 12 knives can be missing
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$row->id}/components", ['missing' => [$ids['Messer'] => 13]])->assertSessionHasErrors('components');
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$row->id}/components", ['missing' => [$ids['Messer'] => 2]])->assertSessionHasNoErrors();
        $this->returnSigned($loan);

        $row->refresh();
        $this->assertSame(ReturnState::Incomplete, $row->return_state);
        $this->assertSame('Es fehlen 2 × Messer.', $row->return_note);
        $this->assertSame(['Messer' => 2, 'Gabel' => 0], $sets->components()->pluck('missing', 'name')->all());
        $this->assertSame(1, LoanComponentCheck::count());
    }

    public function test_a_row_issued_without_component_checks_compares_with_the_item(): void
    {
        // issued before components were checked: the row has no checks of the issue, the item
        // already missed a screwdriver
        $case = $this->toolCase();
        $ids = $this->componentIds($case);
        $loan = $this->issued([$case]);
        $row = $loan->positions()->firstOrFail();
        $row->componentChecks()->delete();
        $case->components()->update(['missing' => 0]);
        $case->components()->whereKey($ids['Schraubendreher'])->update(['missing' => 1]);
        $admin = $this->admin();

        $this->actingAs($admin)->get("/loans/{$loan->id}/return")->assertInertia(fn ($page) => $page->where('rows.0.components.list.1.before', 1));
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0, $ids['Schraubendreher'] => 1]])->assertSessionHasNoErrors();
        $this->returnSigned($loan);

        $this->assertNull($row->refresh()->return_state);
        $this->assertSame(LoanStatus::Closed, $loan->refresh()->status);
        $this->assertSame(['Hammer' => 0, 'Schraubendreher' => 1], $case->components()->pluck('missing', 'name')->all());
    }

    public function test_returns_of_the_same_set_add_up(): void
    {
        $sets = $this->cutlery();
        $ids = $this->componentIds($sets);
        $admin = $this->admin();
        foreach ([[1, 2], [3, 4]] as [$from, $to]) {
            $loan = $this->issued([[$sets, 2]], now()->addDays($from), now()->addDays($to));
            $row = $loan->positions()->firstOrFail();
            $this->actingAs($admin)->post("/loans/{$loan->id}/return/check", ['row_id' => $row->id, 'quantity' => 2]);
            $this->actingAs($admin)->post("/loans/{$loan->id}/return/rows/{$row->id}/components", ['missing' => [$ids['Messer'] => 2]])->assertSessionHasNoErrors();
            $this->returnSigned($loan);
        }

        $this->assertSame(['Messer' => 4, 'Gabel' => 0], $sets->components()->pluck('missing', 'name')->all());
    }

    public function test_a_tick_can_be_taken_back_and_only_open_rows_take_ticks(): void
    {
        $case = $this->toolCase();
        $ids = $this->componentIds($case);
        $loan = $this->confirmed([$case]);
        $admin = $this->admin();
        $row = $loan->positions()->firstOrFail();

        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0]]);
        $this->assertSame(1, $row->componentChecks()->count());
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => null]])->assertSessionHasNoErrors();
        $this->assertSame(0, $row->componentChecks()->count());

        $plain = $this->item();
        $other = $this->confirmed([$plain]);
        $plainRow = $other->positions()->firstOrFail();
        $this->actingAs($admin)->post("/loans/{$other->id}/issue/rows/{$plainRow->id}/components", ['missing' => [$ids['Hammer'] => 0]])->assertSessionHasErrors('components');
        // a row of another loan
        $this->actingAs($admin)->post("/loans/{$other->id}/issue/rows/{$row->id}/components", ['missing' => [$ids['Hammer'] => 0]])->assertNotFound();
    }

    public function test_components_of_box_contents_are_ticked_on_their_row(): void
    {
        $box = $this->item(['name' => 'Kiste', 'is_container' => true]);
        $case = $this->toolCase();
        $case->forceFill(['location_id' => null, 'container_id' => $box->id])->save();
        $ids = $this->componentIds($case);
        $loan = $this->confirmed([$box]);
        $admin = $this->admin();
        app(IssueLoan::class)->prepare($loan);
        $child = LoanItem::where('loan_id', $loan->id)->whereNotNull('parent_id')->firstOrFail();

        $this->actingAs($admin)->get("/loans/{$loan->id}/issue")->assertInertia(fn ($page) => $page->where('rows.1.components.list.0.name', 'Hammer'));
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/check", ['code' => $box->number]);
        $this->actingAs($admin)->post("/loans/{$loan->id}/issue/rows/{$child->id}/components", ['missing' => [$ids['Hammer'] => 0, $ids['Schraubendreher'] => 0]]);
        $this->sign($loan);

        $this->assertNotNull($case->refresh()->components_checked_at);
        $list = $loan->documents()->where('type', DocumentType::MaterialList)->firstOrFail();
        $this->assertSame('Hammer', $list->snapshot['positions'][1]['components'][0]['name']);
    }
}

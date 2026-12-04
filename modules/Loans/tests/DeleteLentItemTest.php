<?php

namespace Modules\Loans\Tests;

/**
 * An item listed in a loan, also a draft, can not be deleted, only retired; the list skips it and
 * deletes the rest (App\Actions\Inventory\DeleteItem, ItemExtensions::usedBy()).
 */
class DeleteLentItemTest extends LoansTestCase
{
    public function test_an_item_in_a_draft_is_kept_and_the_others_are_deleted(): void
    {
        $planned = $this->item(['number' => 'PLAN-1']);
        $loan = $this->draft([$planned]);
        $fresh = $this->item();

        $this->actingAs($this->admin())
            ->post('/inventory/batch/delete', ['ids' => [$planned->id, $fresh->id]])
            ->assertSessionHas('success', '1 Gegenstand gelöscht.')
            ->assertSessionHas('warning', fn (string $warning) => str_contains($warning, "PLAN-1 steht im Verleih {$loan->number}"));

        $this->assertNotNull($planned->fresh());
        $this->assertNull($fresh->fresh());

        $this->actingAs($this->admin())->delete("/inventory/items/{$planned->id}")->assertSessionHasErrors('item');
        $this->assertNotNull($planned->fresh());
    }
}

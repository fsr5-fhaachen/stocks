<?php

namespace Modules\Loans\Tests;

use App\Models\Item;
use App\Models\ItemUnit;
use App\Support\Inventory\StockMigration;
use Illuminate\Support\Facades\DB;
use Modules\Loans\Actions\ReturnLoan;
use Modules\Loans\Actions\StowItem;
use Modules\Loans\Enums\LoanStatus;
use Modules\Loans\Support\LoanAwayItems;

/**
 * The move to stock per place (App\Support\Inventory\StockMigration) with loans: what is out or
 * back but not inspected stays away, so the quantity of a bulk item is always its stock at places
 * plus what is away.
 */
class StockMigrationTest extends LoansTestCase
{
    /**
     * Back to the old model: no stock per place, the bulk item lies at one place with all its
     * pieces (lent ones included).
     */
    private function toOldModel(Item $item, ?Item $box = null): void
    {
        $item->stocks()->delete();
        DB::table('items')->where('id', $item->id)->update([
            'location_id' => $box === null ? $this->shelf->id : null,
            'container_id' => $box?->id,
        ]);
    }

    private function assertQuantityIsStockPlusAway(Item $item, int $quantity): void
    {
        $item->refresh();
        $away = app(LoanAwayItems::class)->awayQuantities([$item->id])[$item->id] ?? 0;
        $this->assertSame($quantity, $item->quantity);
        $this->assertSame($item->quantity, (int) $item->stocks()->sum('quantity') + $away);
    }

    public function test_bulk_rows_back_but_not_inspected_stay_away_until_the_inspection(): void
    {
        ItemUnit::firstOrCreate(['name' => 'Rollen'])->forceFill(['is_consumable' => true])->save();
        $tape = $this->item(['kind' => 'bulk', 'quantity' => 10, 'unit' => 'Rollen']);
        $box = $this->item(['is_container' => true]);
        $ties = $this->item(['kind' => 'bulk', 'quantity' => 6, 'unit' => 'Rollen', 'location_id' => null, 'container_id' => $box->id]);
        $loan = $this->issued([[$tape, 4], $box]);
        $admin = $this->admin();
        $return = app(ReturnLoan::class);
        $return->acceptUnchecked($admin, $loan, ['returner' => self::SIGNATURE, 'receiver' => self::SIGNATURE], false, 'Erika Muster', 'PHPUnit');
        $this->assertSame(LoanStatus::ReturnedUnchecked, $loan->refresh()->status);
        $this->toOldModel($tape);
        $this->toOldModel($ties, $box);

        StockMigration::run();

        $rows = $loan->loanItems()->get()->keyBy('item_id');
        $this->assertNull($rows[$tape->id]->stowed_at);
        $this->assertNull($rows[$ties->id]->stowed_at);
        $this->assertEquals(["L{$this->shelf->id}" => 6], $tape->stocks()->pluck('quantity', 'place_key')->map(fn ($quantity) => (int) $quantity)->all());
        $this->assertSame(0, (int) $ties->stocks()->sum('quantity'));
        $this->assertQuantityIsStockPlusAway($tape, 10);
        $this->assertQuantityIsStockPlusAway($ties, 6);

        // the inspection: of the tape 1 back, 2 used up, 1 missing; of the ties in the box 3 back,
        // 1 used up, 2 missing
        $return->check($admin, $loan, true, null, $rows[$tape->id]->id, 1, [], 2);
        $return->check($admin, $loan, true, null, $rows[$ties->id]->id, 3, [], 1);
        $return->check($admin, $loan, true, null, $rows[$box->id]->id);
        $return->completeInspection($admin, $loan->refresh());

        $this->assertSame(1, $rows[$tape->id]->refresh()->missing_quantity);
        $this->assertSame(2, $rows[$ties->id]->refresh()->missing_quantity);
        $this->assertQuantityIsStockPlusAway($tape, 8);
        // the pieces in the box went back into it
        $this->assertNotNull($rows[$ties->id]->stowed_at);
        $this->assertEquals(["B{$box->id}" => 3], $ties->stocks()->pluck('quantity', 'place_key')->map(fn ($quantity) => (int) $quantity)->all());
        $this->assertQuantityIsStockPlusAway($ties, 5);

        // the tape that came back is put away
        $this->assertTrue(StowItem::pending()->whereKey($rows[$tape->id]->id)->exists());
        app(StowItem::class)->handle($admin, $rows[$tape->id], 'R1');

        $this->assertEquals(["L{$this->shelf->id}" => 7], $tape->stocks()->pluck('quantity', 'place_key')->map(fn ($quantity) => (int) $quantity)->all());
        $this->assertSame([$tape->id => 1], app(LoanAwayItems::class)->awayQuantities([$tape->id]));
        $this->assertQuantityIsStockPlusAway($tape, 8);
    }

    public function test_bulk_rows_inspected_but_not_put_away_count_as_put_away(): void
    {
        $benches = $this->item(['kind' => 'bulk', 'quantity' => 40, 'unit' => 'Stück']);
        $loan = $this->issued([[$benches, 20]]);
        $admin = $this->admin();
        $return = app(ReturnLoan::class);
        $return->check($admin, $loan, false, null, $loan->positions()->first()->id);
        $return->complete($admin, $loan, ['returner' => self::SIGNATURE, 'receiver' => self::SIGNATURE], false, 'Erika Muster', 'PHPUnit');
        $this->toOldModel($benches);

        StockMigration::run();

        $this->assertNotNull($loan->positions()->first()->stowed_at);
        $this->assertEquals(["L{$this->shelf->id}" => 40], $benches->stocks()->pluck('quantity', 'place_key')->map(fn ($quantity) => (int) $quantity)->all());
        $this->assertQuantityIsStockPlusAway($benches, 40);
    }
}

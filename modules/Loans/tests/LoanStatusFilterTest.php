<?php

namespace Modules\Loans\Tests;

/**
 * Filter "Verleih" of the item list (LoanStatusFilter): issued, overdue, not lent.
 */
class LoanStatusFilterTest extends LoansTestCase
{
    /**
     * @return list<string>
     */
    private function numbers(string $loan): array
    {
        $numbers = [];
        $this->actingAs($this->admin())->get("/inventory/items?grouped=0&loan={$loan}")->assertOk()
            ->assertInertia(function ($page) use (&$numbers) {
                $numbers = array_column($page->toArray()['props']['items']['data'], 'number');
            });

        return $numbers;
    }

    public function test_the_list_filters_by_loan_status(): void
    {
        $lent = $this->item();
        $late = $this->item();
        $free = $this->item();
        $this->issued([$lent]);
        $this->issued([$late], now()->subDays(3), now()->subDay());

        $this->assertEqualsCanonicalizing([$lent->number, $late->number], $this->numbers('issued'));
        $this->assertSame([$late->number], $this->numbers('overdue'));
        $this->assertContains($free->number, $this->numbers('available'));
        $this->assertNotContains($lent->number, $this->numbers('available'));
        // an unknown value filters nothing
        $this->assertContains($lent->number, $this->numbers('nonsense'));

        $this->actingAs($this->admin())->get('/inventory/items')
            ->assertInertia(fn ($page) => $page->where('moduleFilters.0.key', 'loan')->has('moduleFilters.0.options', 6));
    }
}

<?php

namespace Modules\Events\Tests;

use Modules\Events\Support\ShiftAssigner;
use PHPUnit\Framework\TestCase;

/**
 * The draw without database (concept 8.3): scarcest shift first, fair share before wish, never
 * "will gar nicht", no overlaps, limits per person and per day (F17), reinforcement as the last
 * round (F20), the same seed gives the same result, and big plans stay fast.
 */
class ShiftAssignerTest extends TestCase
{
    /**
     * @return array{id: int, day: int, from: int, to: int, minutes: int, capacity: int, optional: int}
     */
    private function shift(int $id, int $from, int $to, int $capacity = 1, int $optional = 0, int $day = 1): array
    {
        return ['id' => $id, 'day' => $day, 'from' => $from, 'to' => $to, 'minutes' => $to - $from, 'capacity' => $capacity, 'optional' => $optional];
    }

    /**
     * @param  list<int>  $covers
     * @param  array<string, mixed>  $extra
     * @return array{id: int, covers: list<int>, partial: list<int>, avoid: list<int>, want: list<int>, max: int|null, complete: bool}
     */
    private function helper(int $id, array $covers, array $extra = []): array
    {
        return ['id' => $id, 'covers' => $covers, 'partial' => [], 'avoid' => [], 'want' => [], 'max' => null, 'complete' => true, ...$extra];
    }

    /**
     * @param  list<array{0: int, 1: int}>  $pairs
     * @return array<int, list<int>>
     */
    private function byShift(array $pairs): array
    {
        $result = [];
        foreach ($pairs as [$shift, $helper]) {
            $result[$shift][] = $helper;
        }
        ksort($result);

        return $result;
    }

    public function test_the_scarcest_shift_is_filled_first(): void
    {
        // only helper 1 can do shift 2; shift 1 can be done by both
        $result = (new ShiftAssigner)->assign(
            [$this->shift(1, 0, 60), $this->shift(2, 0, 60)],
            [$this->helper(1, [1, 2]), $this->helper(2, [1])],
            [], 7, 3,
        );

        $this->assertSame([1 => [2], 2 => [1]], $this->byShift($result['assigned']));
        $this->assertSame([], $result['open']);
    }

    public function test_avoid_is_never_drawn_and_the_reason_is_counted(): void
    {
        $result = (new ShiftAssigner)->assign(
            [$this->shift(1, 0, 60)],
            [$this->helper(1, [1], ['avoid' => [1]]), $this->helper(2, [], ['partial' => [1]])],
            [], 7, 3,
        );

        $this->assertSame([], $result['assigned']);
        $this->assertSame(1, $result['open'][0]['places']);
        $this->assertSame(1, $result['open'][0]['counts']['avoid']);
        $this->assertSame(1, $result['open'][0]['counts']['partial']);
    }

    public function test_no_overlaps_and_existing_assignments_count(): void
    {
        // helper 1 is already in shift 1 (by hand); shift 2 overlaps it
        $result = (new ShiftAssigner)->assign(
            [$this->shift(1, 0, 60), $this->shift(2, 30, 90)],
            [$this->helper(1, [1, 2])],
            [[1, 1]], 7, 3,
        );

        $this->assertSame([], $result['assigned']);
        $this->assertSame(1, $result['open'][0]['counts']['overlap']);
    }

    public function test_fair_share_comes_before_a_wish(): void
    {
        // helper 1 wishes everything, helper 2 has no wish: both get one shift
        $result = (new ShiftAssigner)->assign(
            [$this->shift(1, 0, 60), $this->shift(2, 60, 120)],
            [$this->helper(1, [1, 2], ['want' => [1, 2]]), $this->helper(2, [1, 2])],
            [], 3, 3,
        );

        $helpers = array_map(fn (array $pair) => $pair[1], $result['assigned']);
        sort($helpers);
        $this->assertSame([1, 2], $helpers);
    }

    public function test_the_limits_per_person_and_per_day(): void
    {
        $shifts = [$this->shift(1, 0, 60), $this->shift(2, 60, 120), $this->shift(3, 120, 180), $this->shift(4, 1440, 1500, day: 2)];

        // at most two a day: the third shift of day 1 stays open, day 2 is fine
        $perDay = (new ShiftAssigner)->assign($shifts, [$this->helper(1, [1, 2, 3, 4])], [], 7, 2);
        $this->assertCount(3, $perDay['assigned']);
        $this->assertSame(1, $perDay['open'][0]['counts']['max']);

        // the helper's own "höchstens 1"
        $own = (new ShiftAssigner)->assign($shifts, [$this->helper(1, [1, 2, 3, 4], ['max' => 1])], [], 7, 3);
        $this->assertCount(1, $own['assigned']);
    }

    public function test_reinforcement_comes_last(): void
    {
        // shift 1 needs one and takes one more as reinforcement, shift 2 needs one
        $result = (new ShiftAssigner)->assign(
            [$this->shift(1, 0, 60, 1, 1), $this->shift(2, 60, 120)],
            [$this->helper(1, [1, 2]), $this->helper(2, [1, 2]), $this->helper(3, [1])],
            [], 11, 3,
        );

        $byShift = $this->byShift($result['assigned']);
        $this->assertCount(2, $byShift[1]);
        $this->assertCount(1, $byShift[2]);
        $this->assertSame(0, $result['optionalOpen']);
    }

    public function test_incomplete_helpers_are_left_out_unless_asked(): void
    {
        $shifts = [$this->shift(1, 0, 60)];
        $helpers = [$this->helper(1, [1], ['complete' => false])];

        $this->assertSame([], (new ShiftAssigner)->assign($shifts, $helpers, [], 7, 3)['assigned']);
        $this->assertSame([[1, 1]], (new ShiftAssigner)->assign($shifts, $helpers, [], 7, 3, false)['assigned']);
    }

    public function test_the_same_seed_gives_the_same_result(): void
    {
        $shifts = array_map(fn (int $index) => $this->shift($index, $index * 60, $index * 60 + 60, 2), range(1, 8));
        $helpers = array_map(fn (int $index) => $this->helper($index, range(1, 8)), range(1, 12));

        $first = (new ShiftAssigner)->assign($shifts, $helpers, [], 42, 3);
        $this->assertSame($first, (new ShiftAssigner)->assign($shifts, $helpers, [], 42, 3));
        $this->assertCount(16, $first['assigned']);
    }

    public function test_only_draws_for_the_given_helpers(): void
    {
        $result = (new ShiftAssigner)->assign(
            [$this->shift(1, 0, 60), $this->shift(2, 60, 120)],
            [$this->helper(1, [1, 2]), $this->helper(2, [1, 2])],
            [], 7, 3, true, [2],
        );

        $this->assertSame([2], array_values(array_unique(array_map(fn (array $pair) => $pair[1], $result['assigned']))));
    }

    public function test_a_big_plan_is_drawn_quickly(): void
    {
        // 500 shifts over 5 days, 300 helpers with random times
        mt_srand(3);
        $shifts = [];
        for ($index = 1; $index <= 500; $index++) {
            $day = intdiv($index - 1, 100);
            $from = $day * 1440 + 600 + (($index * 37) % 600);
            $shifts[] = $this->shift($index, $from, $from + 120, mt_rand(1, 3), mt_rand(0, 1), $day + 1);
        }
        $helpers = [];
        for ($index = 1; $index <= 300; $index++) {
            $covers = array_values(array_filter(range(1, 500), fn () => mt_rand(1, 100) <= 15));
            $helpers[] = $this->helper($index, $covers, ['want' => array_slice($covers, 0, 5), 'avoid' => []]);
        }

        $started = microtime(true);
        $result = (new ShiftAssigner)->assign($shifts, $helpers, [], 5, 3);

        $this->assertLessThan(3.0, microtime(true) - $started);
        $this->assertNotEmpty($result['assigned']);
    }
}

<?php

namespace Modules\Events\Support;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The draw ("Auslosen") without the database: fills the needed places of the shifts with helpers
 * who have time and do not refuse the shift, scarcest shifts first, a fair share of the work
 * before wishes; then the places of reinforcement as the last round (answer F20). The same seed
 * gives the same result as long as the input does not change. AssignShifts loads, locks and
 * saves; this class only decides.
 *
 * Rules: a helper covers the whole shift with free time, does not refuse it, has no overlapping
 * shift (end on start is fine), stays below the own "höchstens" and below "maxPerDay" shifts per
 * plan day (answer F17). Existing assignments stay and count.
 */
class ShiftAssigner
{
    /** @var array<int, array{id: int, day: int, from: int, to: int, minutes: int, capacity: int, optional: int}> */
    private array $shifts = [];

    /** @var array<int, array{id: int, covers: array<int, true>, partial: array<int, true>, avoid: array<int, true>, want: array<int, true>, max: int|null, complete: bool}> */
    private array $helpers = [];

    /** @var array<int, array<int, true>> helper ids per shift */
    private array $inShift = [];

    /** @var array<int, list<int>> shift ids per helper */
    private array $shiftsOf = [];

    /** @var array<int, int> minutes per helper */
    private array $load = [];

    /** @var array<int, int> rank of the helper in the shuffled list */
    private array $rank = [];

    /** @var list<array{0: int, 1: int}> new assignments [shift, helper] */
    private array $new = [];

    private int $fairTotal = 0;

    private int $pool = 1;

    /**
     * @param  list<array{id: int, day: int, from: int, to: int, minutes: int, capacity: int, optional: int}>  $shifts  from/to: minutes from the start of the plan (overlaps over midnight)
     * @param  list<array{id: int, covers: list<int>, partial: list<int>, avoid: list<int>, want: list<int>, max: int|null, complete: bool}>  $helpers  shifts covered completely, partly, refused, wished
     * @param  list<array{0: int, 1: int}>  $existing  assignments that stay [shift, helper]
     * @param  list<int>|null  $only  draw only for these helpers (a late signup, answer F19)
     * @return array{assigned: list<array{0: int, 1: int}>, open: list<array{shift: int, places: int, counts: array<string, int>}>, optionalOpen: int}
     */
    public function assign(array $shifts, array $helpers, array $existing, int $seed, int $maxPerDay, bool $onlyComplete = true, ?array $only = null): array
    {
        foreach ($shifts as $shift) {
            $this->shifts[$shift['id']] = $shift;
            $this->inShift[$shift['id']] = [];
        }
        ksort($this->shifts);
        foreach ($helpers as $helper) {
            $this->helpers[$helper['id']] = [
                ...$helper,
                'covers' => array_fill_keys($helper['covers'], true),
                'partial' => array_fill_keys($helper['partial'], true),
                'avoid' => array_fill_keys($helper['avoid'], true),
                'want' => array_fill_keys($helper['want'], true),
            ];
            $this->shiftsOf[$helper['id']] = [];
            $this->load[$helper['id']] = 0;
        }
        ksort($this->helpers);
        foreach ($existing as [$shiftId, $helperId]) {
            if (isset($this->shifts[$shiftId], $this->helpers[$helperId])) {
                $this->take($shiftId, $helperId, false);
            }
        }

        $pool = array_keys(array_filter($this->helpers, fn (array $helper) => (! $onlyComplete || $helper['complete']) && ($only === null || in_array($helper['id'], $only, true))));
        $pool = (new Randomizer(new Mt19937($seed)))->shuffleArray($pool);
        $this->rank = array_flip($pool);
        $this->pool = max(1, count($pool));
        foreach ($this->shifts as $shift) {
            $this->fairTotal += $shift['capacity'] * $shift['minutes'];
        }

        $this->fill(fn (array $shift) => $shift['capacity'], $pool, $maxPerDay);
        $this->improve($pool, $maxPerDay);
        // reinforcement only where the needed places are full, never paid with needed places
        $this->fill(fn (array $shift) => count($this->inShift[$shift['id']]) >= $shift['capacity'] ? $shift['capacity'] + $shift['optional'] : 0, $pool, $maxPerDay);

        $open = [];
        $optionalOpen = 0;
        foreach ($this->shifts as $id => $shift) {
            $count = count($this->inShift[$id]);
            if ($count < $shift['capacity']) {
                $open[] = ['shift' => $id, 'places' => $shift['capacity'] - $count, 'counts' => $this->reasons($id, $maxPerDay, $onlyComplete)];
            } else {
                $optionalOpen += max(0, $shift['capacity'] + $shift['optional'] - $count);
            }
        }

        return ['assigned' => $this->new, 'open' => $open, 'optionalOpen' => $optionalOpen];
    }

    /**
     * Greedy rounds: the shift with the fewest candidates per free place first, then the helper
     * with the best key.
     *
     * @param  callable(array): int  $limit  places of a shift in this round
     * @param  list<int>  $pool
     */
    private function fill(callable $limit, array $pool, int $maxPerDay): void
    {
        $candidates = [];
        foreach ($this->shifts as $id => $shift) {
            if ($limit($shift) > count($this->inShift[$id])) {
                $candidates[$id] = array_fill_keys(array_filter($pool, fn (int $helper) => $this->fits($helper, $id, $maxPerDay)), true);
            }
        }

        while ($candidates !== []) {
            $best = null;
            $bestScore = null;
            foreach ($candidates as $id => $list) {
                $free = $limit($this->shifts[$id]) - count($this->inShift[$id]);
                if ($free <= 0 || $list === []) {
                    unset($candidates[$id]);

                    continue;
                }
                $score = [count($list) / $free, $this->shifts[$id]['from'], $id];
                if ($bestScore === null || $score < $bestScore) {
                    [$best, $bestScore] = [$id, $score];
                }
            }
            if ($best === null) {
                break;
            }

            $minutes = $this->shifts[$best]['minutes'];
            $helper = collect(array_keys($candidates[$best]))->sortBy(fn (int $helper) => $this->key($helper, $best, $minutes))->first();
            $this->take($best, $helper, true);

            // only helpers who still fit stay candidates
            foreach ($candidates as $id => $list) {
                if (isset($list[$helper]) && ! $this->fits($helper, $id, $maxPerDay)) {
                    unset($candidates[$id][$helper]);
                }
            }
        }
    }

    /**
     * Order of the helpers for a shift: above the fair share the load decides before the wish,
     * below it the wish first, then load, number of shifts and the drawn rank.
     *
     * @return list<int>
     */
    private function key(int $helper, int $shift, int $minutes): array
    {
        $over = ($this->load[$helper] + $minutes) * $this->pool > $this->fairTotal ? 1 : 0;

        return [
            $over,
            $over ? $this->load[$helper] : 0,
            isset($this->helpers[$helper]['want'][$shift]) ? 0 : 1,
            $this->load[$helper],
            count($this->shiftsOf[$helper]),
            $this->rank[$helper] ?? PHP_INT_MAX,
        ];
    }

    /**
     * A needed place still open, a helper with time who is blocked by a drawn shift t: move the
     * helper over and fill t with somebody free (one more place filled). At most three rounds.
     *
     * @param  list<int>  $pool
     */
    private function improve(array $pool, int $maxPerDay): void
    {
        for ($round = 0; $round < 3; $round++) {
            $moved = false;
            foreach ($this->shifts as $id => $shift) {
                if (count($this->inShift[$id]) >= $shift['capacity']) {
                    continue;
                }
                foreach ($pool as $helper) {
                    if (! $this->basic($helper, $id) || isset($this->inShift[$id][$helper])) {
                        continue;
                    }
                    foreach ($this->newShiftsOf($helper) as $other) {
                        if ($other === $id || ! $this->overlaps($id, $other)) {
                            continue;
                        }
                        $this->release($other, $helper);
                        $replacement = $this->fits($helper, $id, $maxPerDay)
                            ? collect($pool)->first(fn (int $free) => $free !== $helper && $this->fits($free, $other, $maxPerDay))
                            : null;
                        if ($replacement !== null) {
                            $this->take($id, $helper, true);
                            $this->take($other, $replacement, true);
                            $moved = true;

                            continue 3;
                        }
                        $this->take($other, $helper, true);
                    }
                }
            }
            if (! $moved) {
                return;
            }
        }
    }

    /**
     * Time and wish allow the shift (the other rules aside).
     */
    private function basic(int $helper, int $shift): bool
    {
        $data = $this->helpers[$helper];

        return isset($data['covers'][$shift]) && ! isset($data['avoid'][$shift]);
    }

    private function fits(int $helper, int $shift, int $maxPerDay): bool
    {
        if (! $this->basic($helper, $shift) || isset($this->inShift[$shift][$helper])) {
            return false;
        }

        return $this->blockedBy($helper, $shift, $maxPerDay) === null;
    }

    /**
     * Why a helper with time cannot take the shift: "overlap", "max" or null.
     */
    private function blockedBy(int $helper, int $shift, int $maxPerDay): ?string
    {
        $day = $this->shifts[$shift]['day'];
        $sameDay = 0;
        foreach ($this->shiftsOf[$helper] as $other) {
            if ($this->overlaps($shift, $other)) {
                return 'overlap';
            }
            if ($this->shifts[$other]['day'] === $day) {
                $sameDay++;
            }
        }
        $max = $this->helpers[$helper]['max'];
        if (($max !== null && count($this->shiftsOf[$helper]) >= $max) || $sameDay >= $maxPerDay) {
            return 'max';
        }

        return null;
    }

    private function overlaps(int $a, int $b): bool
    {
        return $this->shifts[$a]['from'] < $this->shifts[$b]['to'] && $this->shifts[$b]['from'] < $this->shifts[$a]['to'];
    }

    private function take(int $shift, int $helper, bool $isNew): void
    {
        $this->inShift[$shift][$helper] = true;
        $this->shiftsOf[$helper][] = $shift;
        $this->load[$helper] += $this->shifts[$shift]['minutes'];
        if ($isNew) {
            $this->new[] = [$shift, $helper];
        }
    }

    private function release(int $shift, int $helper): void
    {
        unset($this->inShift[$shift][$helper]);
        $this->shiftsOf[$helper] = array_values(array_diff($this->shiftsOf[$helper], [$shift]));
        $this->load[$helper] -= $this->shifts[$shift]['minutes'];
        $this->new = array_values(array_filter($this->new, fn (array $pair) => $pair !== [$shift, $helper]));
    }

    /**
     * Shifts of a helper given in this draw (only those may move).
     *
     * @return list<int>
     */
    private function newShiftsOf(int $helper): array
    {
        return array_values(array_map(fn (array $pair) => $pair[0], array_filter($this->new, fn (array $pair) => $pair[1] === $helper)));
    }

    /**
     * Counts that explain an open shift, over all helpers of the plan.
     *
     * @return array<string, int>
     */
    private function reasons(int $shift, int $maxPerDay, bool $onlyComplete): array
    {
        $counts = ['free' => 0, 'partial' => 0, 'avoid' => 0, 'overlap' => 0, 'max' => 0, 'incomplete' => 0];
        foreach ($this->helpers as $id => $helper) {
            if (isset($this->inShift[$shift][$id])) {
                continue;
            }
            if (! isset($helper['covers'][$shift])) {
                if (isset($helper['partial'][$shift])) {
                    $counts['partial']++;
                }

                continue;
            }
            if ($onlyComplete && ! $helper['complete']) {
                $counts['incomplete']++;
            } elseif (isset($helper['avoid'][$shift])) {
                $counts['avoid']++;
            } else {
                $counts[$this->blockedBy($id, $shift, $maxPerDay) ?? 'free']++;
            }
        }

        return $counts;
    }
}

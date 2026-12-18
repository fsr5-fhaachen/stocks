<?php

namespace Modules\Events\Support;

use Illuminate\Support\Collection;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;

/**
 * Pages of the shift plan as pdf, laid out like the calendar of the tab: a time axis on the left,
 * a column per name of the shifts (floaters on the right), blocks placed by their time. The
 * window of a day is scaled to the height of one landscape page; columns that do not fit side by
 * side go on further pages, each with the time axis again, split evenly ("1 of 2").
 */
class ShiftPlanPrint
{
    /** height of the grid on an A4 landscape page with title and column heads, in mm */
    public const GRID_HEIGHT = 160.0;

    /** width of the grid beside the time axis, in mm */
    public const GRID_WIDTH = 255.0;

    /** narrowest column that still holds "Bierausschank" and a time, in mm */
    public const MIN_COLUMN_WIDTH = 40.0;

    /** a line of the block text (6.5 pt), in mm */
    public const LINE_HEIGHT = 2.9;

    /** labels on the time axis stand at least this far apart, in mm */
    private const MIN_LABEL_GAP = 4.0;

    /**
     * @return list<array{day: ShiftPlanDay, part: int, parts: int, columns: list<array{key: string, title: string, blocks: list<array<string, mixed>>}>, columnWidth: float, labels: list<array{top: float, text: string}>, lines: list<float>}>
     */
    public function pages(ShiftPlan $plan): array
    {
        $plan->loadMissing('days.shifts');
        $columns = $plan->columns();
        $pages = [];

        foreach ($plan->days as $day) {
            $keys = [...$columns, ...($day->shifts->contains('is_floater', true) ? [ShiftPlan::FLOATER_COLUMN] : [])];
            if ($day->shifts->isEmpty()) {
                $pages[] = $this->page($day, [], 1, 1, $plan->slot_minutes, self::GRID_WIDTH);

                continue;
            }

            $perPage = max(1, (int) floor(self::GRID_WIDTH / self::MIN_COLUMN_WIDTH));
            $parts = (int) ceil(count($keys) / $perPage);
            // the same number of columns on every page: 7 columns are 4 + 3, not 6 + 1
            $chunks = array_chunk($keys, (int) ceil(count($keys) / $parts));
            $width = self::GRID_WIDTH / max(1, count($chunks[0]));

            foreach ($chunks as $index => $chunk) {
                $pages[] = $this->page($day, $this->columnsOf($day, $chunk, $width), $index + 1, count($chunks), $plan->slot_minutes, $width);
            }
        }

        return $pages;
    }

    /**
     * @param  list<array{key: string, title: string, blocks: list<array<string, mixed>>}>  $columns
     * @return array{day: ShiftPlanDay, part: int, parts: int, columns: list<array{key: string, title: string, blocks: list<array<string, mixed>>}>, columnWidth: float, labels: list<array{top: float, text: string}>, lines: list<float>}
     */
    private function page(ShiftPlanDay $day, array $columns, int $part, int $parts, int $slotMinutes, float $width): array
    {
        $scale = $this->scale($day);
        $slots = $day->slots($slotMinutes);
        // every n-th slot gets a line and a label, so they do not run into each other on long days
        $every = max(1, (int) ceil(self::MIN_LABEL_GAP / max(0.1, $slotMinutes * $scale)));
        $labels = [];
        $lines = [];
        foreach ($slots as $index => $slot) {
            if ($index % $every === 0) {
                $top = round(($slot['start'] - $day->starts_minute) * $scale, 2);
                $lines[] = $top;
                $labels[] = ['top' => $top, 'text' => substr(Shift::clock($slot['start']), 0, 5)];
            }
        }

        return ['day' => $day, 'part' => $part, 'parts' => $parts, 'columns' => $columns, 'columnWidth' => round($width, 2), 'labels' => $labels, 'lines' => $lines];
    }

    /**
     * mm per minute: the window of the day fills the height of the grid.
     */
    private function scale(ShiftPlanDay $day): float
    {
        return self::GRID_HEIGHT / max(1, $day->ends_minute - $day->starts_minute);
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, title: string, blocks: list<array<string, mixed>>}>
     */
    private function columnsOf(ShiftPlanDay $day, array $keys, float $width): array
    {
        $scale = $this->scale($day);

        return array_map(function (string $key) use ($day, $scale, $width) {
            $shifts = $day->shifts->filter(fn (Shift $shift) => ($shift->is_floater ? ShiftPlan::FLOATER_COLUMN : $shift->name) === $key)->values();
            $lanes = self::lanes($shifts);

            return [
                'key' => $key,
                'title' => $key === ShiftPlan::FLOATER_COLUMN ? 'Springer' : $key,
                'blocks' => $shifts->map(function (Shift $shift) use ($day, $scale, $width, $lanes) {
                    [$lane, $count] = $lanes[$shift->id];
                    // a shift that runs past the window (the window changed later) ends at the edge of the page
                    $end = min($shift->ends_minute, $day->ends_minute);
                    $height = max(2.6, ($end - $shift->starts_minute) * $scale - 0.4);
                    $laneWidth = $width / $count;

                    return [
                        'shift' => $shift,
                        'top' => round(($shift->starts_minute - $day->starts_minute) * $scale + 0.2, 2),
                        'height' => round($height, 2),
                        'left' => round($lane * $laneWidth + 0.4, 2),
                        'width' => round($laneWidth - 0.8, 2),
                        // lines of text that fit beside the padding of the block
                        'lines' => max(1, (int) floor(($height - 1.4) / self::LINE_HEIGHT)),
                    ];
                })->all(),
            ];
        }, $keys);
    }

    /**
     * Lanes of overlapping shifts in one column, like UiTimeGrid (layout.ts): sorted by start,
     * longer first; a group of shifts that overlap one another shares the width.
     *
     * @param  Collection<int, Shift>  $shifts
     * @return array<int, array{0: int, 1: int}> lane and lanes of the group by id of the shift
     */
    public static function lanes(Collection $shifts): array
    {
        $sorted = $shifts->sort(fn (Shift $a, Shift $b) => [$a->starts_minute, $b->ends_minute - $b->starts_minute] <=> [$b->starts_minute, $a->ends_minute - $a->starts_minute])->values();
        $places = [];
        $group = [];
        $laneEnds = [];
        $groupEnd = PHP_INT_MIN;

        $close = function () use (&$group, &$laneEnds, &$places): void {
            foreach ($group as [$id, $lane]) {
                $places[$id] = [$lane, count($laneEnds)];
            }
            $group = [];
            $laneEnds = [];
        };

        foreach ($sorted as $shift) {
            if ($shift->starts_minute >= $groupEnd) {
                $close();
                $groupEnd = $shift->ends_minute;
            }
            $lane = array_search(true, array_map(fn (int $end) => $end <= $shift->starts_minute, $laneEnds), true);
            if ($lane === false) {
                $lane = count($laneEnds);
                $laneEnds[] = $shift->ends_minute;
            } else {
                $laneEnds[$lane] = $shift->ends_minute;
            }
            $group[] = [$shift->id, $lane];
            $groupEnd = max($groupEnd, $shift->ends_minute);
        }
        $close();

        return $places;
    }
}

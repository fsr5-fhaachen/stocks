<?php

namespace Modules\Events\Support;

use Modules\Events\Models\ShiftAvailability;
use Modules\Events\Models\ShiftPlanDay;

/**
 * Free times of helpers ("Wann hast du Zeit?"): merged per day, only inside the window of the day.
 */
class ShiftAvailabilities
{
    /**
     * Sort and merge the times of one day; touching or overlapping times become one.
     *
     * @param  list<array{0: int, 1: int}>  $times
     * @return list<array{0: int, 1: int}>
     */
    public static function merge(array $times): array
    {
        usort($times, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($times as [$start, $end]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /**
     * Cut the free times of all helpers to the window of a day after the window got smaller.
     */
    public static function clip(ShiftPlanDay $day): void
    {
        ShiftAvailability::where('shift_plan_day_id', $day->id)
            ->where(fn ($query) => $query->where('ends_minute', '<=', $day->starts_minute)->orWhere('starts_minute', '>=', $day->ends_minute))
            ->delete();
        ShiftAvailability::where('shift_plan_day_id', $day->id)->where('starts_minute', '<', $day->starts_minute)->update(['starts_minute' => $day->starts_minute]);
        ShiftAvailability::where('shift_plan_day_id', $day->id)->where('ends_minute', '>', $day->ends_minute)->update(['ends_minute' => $day->ends_minute]);
    }
}

<?php

namespace Modules\Events\Support;

use Illuminate\Validation\ValidationException;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;

/**
 * Rules for the times of a shift plan (documentation/EVENTS.md): wall clock minutes in steps of
 * 5, a shift lies inside the window of its day, windows of following days do not overlap, times
 * skipped by the change of the clock do not exist. The grid ("Raster") is only drawing: a shift may
 * end inside a slot.
 */
class ShiftTimes
{
    /**
     * Check the time of a shift on a day.
     *
     * @throws ValidationException
     */
    public function checkShift(ShiftPlanDay $day, int $start, int $end, string $field = 'starts_minute'): void
    {
        if ($start % 5 !== 0 || $end % 5 !== 0) {
            throw ValidationException::withMessages([$field => 'Zeiten gehen in Schritten von 5 Minuten.']);
        }
        if ($end <= $start) {
            throw ValidationException::withMessages(['ends_minute' => 'Das Ende muss nach dem Beginn liegen.']);
        }
        if ($end - $start > 1440) {
            throw ValidationException::withMessages(['ends_minute' => 'Eine Schicht dauert höchstens 24 Stunden.']);
        }
        if ($start < $day->starts_minute || $end > $day->ends_minute) {
            throw ValidationException::withMessages([$field => sprintf(
                'Die Schicht muss im Zeitfenster des Tages liegen (%s, %s bis %s).', $day->label(), Shift::clock($day->starts_minute), Shift::clock($day->ends_minute),
            )]);
        }
        foreach ([$start, $end] as $minute) {
            if (! $day->exists($minute)) {
                throw ValidationException::withMessages([$field => 'Diese Uhrzeit gibt es wegen der Zeitumstellung nicht ('.Shift::clock($minute).').']);
            }
        }
    }

    /**
     * Check the windows of the chosen days: steps of 5, end after start and at most 06:00 of the
     * next day, and a day that ends after midnight does not reach into the window of the next.
     *
     * @param  list<array{date: string, starts_minute: int, ends_minute: int}>  $days  sorted by date
     *
     * @throws ValidationException
     */
    public function checkWindows(array $days): void
    {
        foreach ($days as $index => $day) {
            $field = "days.{$index}.starts_minute";
            if ($day['starts_minute'] % 5 !== 0 || $day['ends_minute'] % 5 !== 0) {
                throw ValidationException::withMessages([$field => 'Zeiten gehen in Schritten von 5 Minuten.']);
            }
            if ($day['starts_minute'] < 0 || $day['starts_minute'] >= 1440 || $day['ends_minute'] <= $day['starts_minute'] || $day['ends_minute'] > ShiftPlanDay::LATEST_MINUTE) {
                throw ValidationException::withMessages([$field => 'Ein Tag beginnt vor Mitternacht und endet nach dem Beginn, spätestens um 06:00 am Folgetag.']);
            }
            $next = $days[$index + 1] ?? null;
            if ($next && date('Y-m-d', strtotime($day['date'].' +1 day')) === $next['date'] && $next['starts_minute'] < $day['ends_minute'] - 1440) {
                throw ValidationException::withMessages([$field => 'Der Tag endet erst nach dem Beginn des nächsten Tages.']);
            }
        }
    }

    /**
     * Check the limits of a plan after a change: at most 300 shifts and 2000 places.
     *
     * @throws ValidationException
     */
    public function checkLimits(ShiftPlan $plan, int $newShifts = 0, int $newPlaces = 0, ?Shift $replaced = null): void
    {
        $shifts = $plan->shifts()->count() + $newShifts - ($replaced?->exists ? 1 : 0);
        $places = (int) $plan->shifts()->sum('capacity') + $newPlaces - ($replaced?->exists ? $replaced->getOriginal('capacity') : 0);
        if ($shifts > ShiftPlan::MAX_SHIFTS) {
            throw ValidationException::withMessages(['name' => 'Ein Schichtplan hat höchstens '.ShiftPlan::MAX_SHIFTS.' Schichten.']);
        }
        if ($places > ShiftPlan::MAX_PLACES) {
            throw ValidationException::withMessages(['capacity' => 'Ein Schichtplan hat höchstens '.ShiftPlan::MAX_PLACES.' benötigte Plätze.']);
        }
    }
}

<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\ShiftAvailabilities;

/**
 * Save the free times of a helper ("Wann hast du Zeit?"): replaces all times, merged per day, only
 * inside the windows of the days of the plan, also the limit "Höchstens n Schichten" and the note
 * to the organizers.
 */
class SaveAvailability
{
    /**
     * @param  list<array{day: int, start: int, end: int}>  $times
     *
     * @throws ValidationException
     */
    public function handle(ShiftHelper $helper, array $times, ?int $maxShifts, ?string $note): void
    {
        DB::transaction(function () use ($helper, $times, $maxShifts, $note) {
            $plan = ShiftPlan::lockForUpdate()->findOrFail($helper->shift_plan_id);
            $days = $plan->days()->get()->keyBy('id');

            $perDay = [];
            foreach ($times as $index => $time) {
                $day = $days->get($time['day']);
                if ($day === null || $time['start'] % 5 !== 0 || $time['end'] % 5 !== 0 || $time['start'] >= $time['end']
                    || $time['start'] < $day->starts_minute || $time['end'] > $day->ends_minute) {
                    throw ValidationException::withMessages(["times.{$index}" => 'Diese Zeit liegt nicht in den Tagen des Plans.']);
                }
                $perDay[$day->id][] = [$time['start'], $time['end']];
            }

            $helper->availabilities()->delete();
            foreach ($perDay as $dayId => $dayTimes) {
                foreach (ShiftAvailabilities::merge($dayTimes) as [$start, $end]) {
                    $helper->availabilities()->create(['shift_plan_day_id' => $dayId, 'starts_minute' => $start, 'ends_minute' => $end]);
                }
            }
            $helper->forceFill([
                'max_shifts' => $maxShifts,
                'note' => filled($note) ? trim($note) : null,
                'availability_saved_at' => now(),
                // the organizers see who changed after the draw (concept 8.6)
                'changed_after_assignment' => $helper->changed_after_assignment || $plan->assigned_at !== null,
            ])->save();
        });
    }
}

<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;
use Modules\Events\Support\ShiftTimes;

/**
 * Create or change a shift, also only its time and day (moving it in the calendar). A change of
 * time, day or place counts up "sequence", so calendar entries of helpers can follow later.
 */
class SaveShift
{
    public function __construct(private readonly ShiftTimes $times) {}

    /**
     * @param  array{shift_plan_day_id: int, name?: string, description?: string|null, place?: string|null, starts_minute: int, ends_minute: int, capacity?: int, optional_capacity?: int, is_floater?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(ShiftPlan $plan, ?Shift $shift, array $data): Shift
    {
        return DB::transaction(function () use ($plan, $shift, $data) {
            // one change of a plan at a time (two people moving the same shift)
            ShiftPlan::whereKey($plan->id)->lockForUpdate()->first();

            $day = ShiftPlanDay::where('shift_plan_id', $plan->id)->find($data['shift_plan_day_id']);
            if ($day === null) {
                throw ValidationException::withMessages(['shift_plan_day_id' => 'Diesen Tag hat der Schichtplan nicht.']);
            }
            $this->times->checkShift($day, $data['starts_minute'], $data['ends_minute']);

            $shift ??= new Shift(['shift_plan_day_id' => $day->id]);
            $shift->fill($data);
            if ($shift->is_floater) {
                $shift->place = null;
            }
            $this->times->checkLimits($plan, $shift->exists ? 0 : 1, (int) $shift->capacity, $shift);

            if ($shift->exists && $shift->isDirty(['shift_plan_day_id', 'starts_minute', 'ends_minute', 'place'])) {
                $shift->sequence++;
                $shift->times_changed_at = now();
            }
            $shift->shift_plan_id = $plan->id;
            $shift->save();

            return $shift;
        });
    }
}

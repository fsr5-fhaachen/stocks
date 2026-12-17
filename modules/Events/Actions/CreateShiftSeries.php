<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;
use Modules\Events\Support\ShiftTimes;

/**
 * "Mehrere anlegen": shifts of the same kind one after the other on one or more days, e.g.
 * "Bierausschank" from 10:00 to 13:30 in 90 minutes: 10:00–11:30, 11:30–13:00, 13:00–13:30. The
 * last one may be shorter, or is left out. All in one go or none.
 */
class CreateShiftSeries
{
    public function __construct(private readonly ShiftTimes $times) {}

    /**
     * Times of the shifts of a series.
     *
     * @return list<array{start: int, end: int, short: bool}>
     */
    public static function blocks(int $start, int $end, int $length, bool $dropShort): array
    {
        $blocks = [];
        for ($from = $start; $from < $end; $from += $length) {
            $to = min($from + $length, $end);
            if ($to - $from < $length && $dropShort) {
                break;
            }
            $blocks[] = ['start' => $from, 'end' => $to, 'short' => $to - $from < $length];
        }

        return $blocks;
    }

    /**
     * @param  array{name: string, description?: string|null, place?: string|null, capacity: int, optional_capacity?: int, is_floater?: bool, day_ids: list<int>, starts_minute: int, ends_minute: int, length: int, drop_short?: bool}  $data
     * @return int number of new shifts
     *
     * @throws ValidationException
     */
    public function handle(ShiftPlan $plan, array $data): int
    {
        $blocks = self::blocks($data['starts_minute'], $data['ends_minute'], $data['length'], (bool) ($data['drop_short'] ?? false));
        if ($blocks === []) {
            throw ValidationException::withMessages(['length' => 'In diese Zeit passt keine ganze Schicht.']);
        }

        return DB::transaction(function () use ($plan, $data, $blocks) {
            ShiftPlan::whereKey($plan->id)->lockForUpdate()->first();
            $days = ShiftPlanDay::where('shift_plan_id', $plan->id)->whereIn('id', $data['day_ids'])->get();
            if ($days->count() !== count(array_unique($data['day_ids']))) {
                throw ValidationException::withMessages(['day_ids' => 'Diesen Tag hat der Schichtplan nicht.']);
            }
            $count = $days->count() * count($blocks);
            $this->times->checkLimits($plan, $count, $count * $data['capacity']);

            foreach ($days as $day) {
                $this->times->checkShift($day, $data['starts_minute'], $data['ends_minute']);
                foreach ($blocks as $block) {
                    $this->times->checkShift($day, $block['start'], $block['end']);
                    $shift = new Shift([
                        ...collect($data)->only(['name', 'description', 'place', 'capacity', 'optional_capacity', 'is_floater'])->all(),
                        'shift_plan_day_id' => $day->id,
                        'starts_minute' => $block['start'],
                        'ends_minute' => $block['end'],
                    ]);
                    if ($shift->is_floater) {
                        $shift->place = null;
                    }
                    $shift->shift_plan_id = $plan->id;
                    $shift->save();
                }
            }

            return $count;
        });
    }
}

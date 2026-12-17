<?php

namespace Modules\Events\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;

/**
 * Rename a column of the calendar: all shifts of that name (not the floaters) get the new name. A
 * name that exists already joins both columns.
 */
class RenameShiftColumn
{
    public function handle(ShiftPlan $plan, string $from, string $to): void
    {
        DB::transaction(function () use ($plan, $from, $to) {
            ShiftPlan::whereKey($plan->id)->lockForUpdate()->first();
            // one by one, so every shift has its entry in the history
            foreach ($plan->shifts()->where('is_floater', false)->where('name', $from)->get() as $shift) {
                /** @var Shift $shift */
                $shift->update(['name' => $to]);
            }
            $order = array_map(fn (string $name) => $name === $from ? $to : $name, $plan->column_order ?? []);
            $plan->update(['column_order' => array_values(array_unique($order))]);
        });
    }
}

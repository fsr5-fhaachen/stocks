<?php

namespace Modules\Events\Actions;

use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;
use Modules\Events\Support\ShiftAvailabilities;
use Modules\Events\Support\ShiftTimes;

/**
 * Create the shift plan of an event or change its settings ("Plan einstellen"): the chosen days
 * with their windows and the grid. Days lie in the time of the event. A day taken away deletes its
 * shifts, but only once the person confirmed it; a window may not shrink below its shifts. A new
 * plan can take the shifts of an earlier one ("Wie letztes Mal").
 */
class SaveShiftPlan
{
    public function __construct(private readonly ShiftTimes $times) {}

    /**
     * @param  array{slot_minutes: int, days: list<array{date: string, starts_minute: int, ends_minute: int}>, confirm_delete?: bool, copy_from?: int|null}  $data
     * @return array{plan: ShiftPlan, skipped: int} skipped: shifts of the earlier plan that did not fit
     *
     * @throws ValidationException
     */
    public function handle(Event $event, array $data): array
    {
        $days = collect($data['days'])->sortBy('date')->values()->all();
        $this->checkDays($event, $days);
        $this->times->checkWindows($days);

        return DB::transaction(function () use ($event, $data, $days) {
            $plan = $event->shiftPlan()->lockForUpdate()->first();
            $isNew = $plan === null;
            $plan ??= new ShiftPlan;
            $plan->event_id = $event->id;
            $plan->slot_minutes = $data['slot_minutes'];
            if ($isNew) {
                $plan->intro = app(Settings::class)->get('events.default_intro');
            }
            $plan->save();

            if (! $isNew) {
                $this->removeDays($plan, array_column($days, 'date'), (bool) ($data['confirm_delete'] ?? false));
            }
            foreach ($days as $day) {
                $existing = $plan->days()->whereDate('date', $day['date'])->first();
                if ($existing) {
                    $this->checkShiftsStayInside($existing, $day['starts_minute'], $day['ends_minute']);
                    $existing->update($day);
                    // free times of helpers end with the window (documentation/EVENTS.md)
                    ShiftAvailabilities::clip($existing);
                } else {
                    $plan->days()->create($day);
                }
            }

            $skipped = 0;
            if ($isNew && ($source = ShiftPlan::find($data['copy_from'] ?? null)) !== null) {
                $skipped = $this->copyShifts($source, $plan);
            }

            return ['plan' => $plan->refresh(), 'skipped' => $skipped];
        });
    }

    /**
     * @param  list<array{date: string, starts_minute: int, ends_minute: int}>  $days
     */
    private function checkDays(Event $event, array $days): void
    {
        if ($days === []) {
            throw ValidationException::withMessages(['days' => 'Wähle mindestens einen Tag.']);
        }
        $first = $event->starts_at->copy()->startOfDay();
        $last = $event->ends_at->copy()->startOfDay();
        foreach ($days as $index => $day) {
            $date = Carbon::parse($day['date'])->startOfDay();
            if ($date->lt($first) || $date->gt($last)) {
                throw ValidationException::withMessages(["days.{$index}.date" => 'Tage liegen im Zeitraum der Veranstaltung ('.$first->format('d.m.').' bis '.$last->format('d.m.').').']);
            }
        }
        if (count(array_unique(array_column($days, 'date'))) !== count($days)) {
            throw ValidationException::withMessages(['days' => 'Jeder Tag kommt nur einmal vor.']);
        }
    }

    /**
     * @param  list<string>  $keep  dates of the chosen days
     */
    private function removeDays(ShiftPlan $plan, array $keep, bool $confirmed): void
    {
        $removed = $plan->days()->get()->reject(fn (ShiftPlanDay $day) => in_array($day->date->format('Y-m-d'), $keep, true));
        $shifts = Shift::whereIn('shift_plan_day_id', $removed->modelKeys())->count();
        if ($shifts > 0 && ! $confirmed) {
            throw ValidationException::withMessages(['confirm_delete' => $shifts === 1
                ? 'An den abgewählten Tagen liegt 1 Schicht. Sie wird gelöscht.'
                : "An den abgewählten Tagen liegen {$shifts} Schichten. Sie werden gelöscht."]);
        }
        foreach ($removed as $day) {
            $day->delete();
        }
    }

    private function checkShiftsStayInside(ShiftPlanDay $day, int $start, int $end): void
    {
        $outside = $day->shifts()->where(fn ($query) => $query->where('starts_minute', '<', $start)->orWhere('ends_minute', '>', $end))->get();
        if ($outside->isNotEmpty()) {
            throw ValidationException::withMessages(['days' => sprintf(
                'Am %s liegen Schichten außerhalb des neuen Zeitfensters: %s. Verschieb sie zuerst.',
                $day->label(), $outside->map(fn (Shift $shift) => "{$shift->name} {$shift->timeLabel()}")->join(', '),
            )]);
        }
    }

    /**
     * Copy the shifts of an earlier plan: its first day to the first new day and so on, times stay.
     * Shifts outside the new windows (or of days without a new day) are left out and counted.
     */
    private function copyShifts(ShiftPlan $source, ShiftPlan $plan): int
    {
        $targets = $plan->days()->get()->values();
        $skipped = 0;
        foreach ($source->days()->with('shifts')->get()->values() as $index => $sourceDay) {
            $target = $targets[$index] ?? null;
            foreach ($sourceDay->shifts as $shift) {
                $fits = $target !== null && $shift->starts_minute >= $target->starts_minute && $shift->ends_minute <= $target->ends_minute
                    && $target->exists($shift->starts_minute) && $target->exists($shift->ends_minute);
                if (! $fits) {
                    $skipped++;

                    continue;
                }
                $copy = $shift->replicate(['sequence', 'times_changed_at']);
                $copy->shift_plan_id = $plan->id;
                $copy->shift_plan_day_id = $target->id;
                $copy->save();
            }
        }
        $plan->update(['column_order' => $source->column_order]);

        return $skipped;
    }
}

<?php

namespace Modules\Events\Support;

use Illuminate\Support\Collection;
use Modules\Events\Enums\ShiftPreferenceLevel;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;

/**
 * Shifts, helpers and assignments of a plan loaded once, with what the draw and the choice by hand
 * need: minutes from the start of the plan (overlaps over midnight), which shifts a helper covers
 * completely or partly, refuses or wishes.
 */
class ShiftPlanState
{
    /** @var Collection<int, Shift> */
    public Collection $shifts;

    /** @var Collection<int, ShiftHelper> */
    public Collection $helpers;

    /** @var Collection<int, ShiftAssignment> */
    public Collection $assignments;

    /** @var array<int, array{from: int, to: int}> */
    private array $times = [];

    public function __construct(public ShiftPlan $plan)
    {
        $plan->load('days');
        $first = $plan->days->first()?->date;
        $offsets = $plan->days->mapWithKeys(fn ($day) => [$day->id => $first ? (int) $first->diffInDays($day->date) * 1440 : 0]);
        $this->shifts = $plan->shifts()->with('day')->orderBy('id')->get()->keyBy('id');
        foreach ($this->shifts as $shift) {
            $offset = $offsets[$shift->shift_plan_day_id] ?? 0;
            $this->times[$shift->id] = ['from' => $offset + $shift->starts_minute, 'to' => $offset + $shift->ends_minute];
        }
        $this->helpers = $plan->helpers()->with(['availabilities', 'preferences'])->orderBy('id')->get()->keyBy('id');
        $this->assignments = ShiftAssignment::whereIn('shift_id', $this->shifts->keys())->orderBy('id')->get();
    }

    /**
     * @return list<array{id: int, day: int, from: int, to: int, minutes: int, capacity: int, optional: int}>
     */
    public function shiftRows(): array
    {
        return $this->shifts->map(fn (Shift $shift) => [
            'id' => $shift->id,
            'day' => $shift->shift_plan_day_id,
            ...$this->times[$shift->id],
            'minutes' => $shift->durationMinutes(),
            'capacity' => $shift->capacity,
            'optional' => $shift->optional_capacity,
        ])->values()->all();
    }

    /**
     * @return list<array{id: int, covers: list<int>, partial: list<int>, avoid: list<int>, want: list<int>, max: int|null, complete: bool}>
     */
    public function helperRows(): array
    {
        return $this->helpers->map(function (ShiftHelper $helper) {
            $covers = [];
            $partial = [];
            foreach ($this->shifts as $shift) {
                if ($helper->covers($shift)) {
                    $covers[] = $shift->id;
                } elseif ($this->touches($helper, $shift)) {
                    $partial[] = $shift->id;
                }
            }
            $levels = $helper->preferences->groupBy(fn ($preference) => $preference->level->value);

            return [
                'id' => $helper->id,
                'covers' => $covers,
                'partial' => $partial,
                'avoid' => $levels->get(ShiftPreferenceLevel::Avoid->value, collect())->pluck('shift_id')->all(),
                'want' => $levels->get(ShiftPreferenceLevel::Want->value, collect())->pluck('shift_id')->all(),
                'max' => $helper->max_shifts,
                'complete' => $helper->preferences_saved_at !== null,
            ];
        })->values()->all();
    }

    /**
     * Free time of the helper overlaps the shift at all.
     */
    public function touches(ShiftHelper $helper, Shift $shift): bool
    {
        return $helper->availabilities->contains(fn ($free) => $free->shift_plan_day_id === $shift->shift_plan_day_id
            && $free->starts_minute < $shift->ends_minute && $free->ends_minute > $shift->starts_minute);
    }

    public function overlaps(Shift $a, Shift $b): bool
    {
        return $this->times[$a->id]['from'] < $this->times[$b->id]['to'] && $this->times[$b->id]['from'] < $this->times[$a->id]['to'];
    }

    /**
     * @return Collection<int, ShiftAssignment>
     */
    public function assignmentsOf(ShiftHelper $helper): Collection
    {
        return $this->assignments->where('shift_helper_id', $helper->id)->values();
    }

    /**
     * @return Collection<int, ShiftAssignment>
     */
    public function assignmentsIn(Shift $shift): Collection
    {
        return $this->assignments->where('shift_id', $shift->id)->values();
    }

    /**
     * @return list<array{0: int, 1: int}>
     */
    public function pairs(?callable $keep = null): array
    {
        return $this->assignments->filter($keep ?? fn () => true)
            ->map(fn (ShiftAssignment $assignment) => [$assignment->shift_id, $assignment->shift_helper_id])->values()->all();
    }
}

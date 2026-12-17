<?php

namespace Modules\Events\Support;

use App\Models\User;
use Modules\Events\Models\Event;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;

/**
 * What the tab "Schichtplan" shows: days with their windows, columns and shifts (times in wall clock
 * minutes of their day), and for a new plan the days of the event and earlier plans to copy.
 */
class ShiftPlanData
{
    /**
     * @return array<string, mixed>
     */
    public function for(Event $event, User $user): array
    {
        $plan = $event->shiftPlan()->with('days')->first();
        $canManage = $user->can('manageShifts', $event);

        return [
            'can_manage' => $canManage,
            'plan' => $plan ? $this->plan($plan) : null,
            'event_days' => $this->eventDays($event),
            'earlier_plans' => $plan === null && $canManage ? $this->earlierPlans($event) : [],
            'defaults' => ['slot_minutes' => 30, 'starts_minute' => 480, 'ends_minute' => 1440],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function plan(ShiftPlan $plan): array
    {
        $shifts = $plan->shifts()->orderBy('starts_minute')->get();

        return [
            'id' => $plan->id,
            'slot_minutes' => $plan->slot_minutes,
            'columns' => $plan->columns(),
            'days' => $plan->days->map(fn (ShiftPlanDay $day) => [
                'id' => $day->id,
                'date' => $day->date->format('Y-m-d'),
                'label' => $day->label(),
                'starts_minute' => $day->starts_minute,
                'ends_minute' => $day->ends_minute,
                'shifts_count' => $shifts->where('shift_plan_day_id', $day->id)->count(),
            ])->values(),
            'shifts' => $shifts->map(fn (Shift $shift) => [
                ...$shift->only(['id', 'shift_plan_day_id', 'name', 'description', 'place', 'starts_minute', 'ends_minute', 'capacity', 'optional_capacity', 'is_floater']),
                'time' => $shift->timeLabel(),
            ])->values(),
            'stats' => [
                'shifts' => $shifts->count(),
                'places' => (int) $shifts->sum('capacity'),
                'optional_places' => (int) $shifts->sum('optional_capacity'),
            ],
        ];
    }

    /**
     * Every calendar day of the event (a plan chooses among them).
     *
     * @return list<array{date: string, label: string}>
     */
    private function eventDays(Event $event): array
    {
        $days = [];
        for ($date = $event->starts_at->copy()->startOfDay(); $date->lte($event->ends_at) && count($days) < 31; $date->addDay()) {
            $days[] = ['date' => $date->format('Y-m-d'), 'label' => $date->locale('de')->isoFormat('dd DD.MM.')];
        }

        return $days;
    }

    /**
     * The newest plans of other events, to take their shifts ("Wie letztes Mal").
     *
     * @return list<array{value: int, label: string}>
     */
    private function earlierPlans(Event $event): array
    {
        return ShiftPlan::select('shift_plans.*')->with('event')->withCount('shifts')->where('shift_plans.event_id', '!=', $event->id)
            ->join('events', 'events.id', '=', 'shift_plans.event_id')->orderByDesc('events.starts_at')
            ->limit(20)->get()
            ->filter(fn (ShiftPlan $plan) => $plan->shifts_count > 0)
            ->map(fn (ShiftPlan $plan) => ['value' => $plan->id, 'label' => "{$plan->event->name} ({$plan->event->starts_at->format('d.m.Y')}, {$plan->shifts_count} Schichten)"])
            ->values()->all();
    }
}

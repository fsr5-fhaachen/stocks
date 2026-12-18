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
    /** plans offered before anything is typed */
    public const SUGGESTIONS = 8;

    /** plans found by a search */
    public const SEARCH_RESULTS = 20;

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
    /**
     * Plans of other events to copy ("Wie letztes Mal"), only those with shifts. Without a search:
     * the plans of events with the same name first (last year's "Sommerfest"), then the newest,
     * together at most SUGGESTIONS. With a search: events whose name contains it, newest first.
     *
     * @return list<array{value: int, label: string}>
     */
    public function earlierPlans(Event $event, ?string $search = null): array
    {
        $query = ShiftPlan::select('shift_plans.*')->with('event')->withCount('shifts')
            ->whereHas('shifts')
            ->where('shift_plans.event_id', '!=', $event->id)
            ->join('events', 'events.id', '=', 'shift_plans.event_id');

        if ($search !== null && trim($search) !== '') {
            $query->where('events.name', 'like', '%'.addcslashes(trim($search), '%_\\').'%')
                ->orderByDesc('events.starts_at')->limit(self::SEARCH_RESULTS);
        } else {
            $query->orderByRaw('lower(events.name) = ? desc', [mb_strtolower($event->name)])
                ->orderByDesc('events.starts_at')->limit(self::SUGGESTIONS);
        }

        return $query->get()
            ->map(fn (ShiftPlan $plan) => ['value' => $plan->id, 'label' => "{$plan->event->name} ({$plan->event->starts_at->format('d.m.Y')}, {$plan->shifts_count} Schichten)"])
            ->values()->all();
    }
}

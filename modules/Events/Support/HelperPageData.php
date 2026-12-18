<?php

namespace Modules\Events\Support;

use App\Models\User;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Models\ShiftPlanDay;

/**
 * Content of the public pages of a shift plan: the signup page and the personal pages of a helper.
 * Never contains other helpers or addresses.
 */
class HelperPageData
{
    /**
     * The plan as the helpers see it: event, days with windows and the shifts.
     *
     * @return array<string, mixed>
     */
    public static function plan(ShiftPlan $plan): array
    {
        $plan->loadMissing('event.responsibleUser', 'days');
        $event = $plan->event;
        $shifts = $plan->shifts()->with('day')->get()->sortBy(fn (Shift $shift) => [$shift->day->date->format('Y-m-d'), $shift->starts_minute, $shift->name]);

        return [
            'id' => $plan->id,
            'event' => [
                'name' => $event->name,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at->toIso8601String(),
                'place' => $event->place,
                'contact' => $event->responsibleUser?->name,
            ],
            'intro' => $plan->intro,
            'slot_minutes' => $plan->slot_minutes,
            'show_names' => $plan->show_names,
            'days' => $plan->days->map(fn (ShiftPlanDay $day) => [
                'id' => $day->id,
                'label' => $day->label(),
                'date' => $day->date->format('Y-m-d'),
                'starts_minute' => $day->starts_minute,
                'ends_minute' => $day->ends_minute,
            ])->values()->all(),
            'shifts' => $shifts->map(fn (Shift $shift) => [
                'id' => $shift->id,
                'day' => $shift->shift_plan_day_id,
                'name' => $shift->name,
                'description' => $shift->description,
                'place' => $shift->place,
                'starts_minute' => $shift->starts_minute,
                'ends_minute' => $shift->ends_minute,
                'time' => $shift->timeLabel(),
                'capacity' => $shift->capacity,
                'optional_capacity' => $shift->optional_capacity,
                'is_floater' => $shift->is_floater,
            ])->values()->all(),
        ];
    }

    /**
     * The own data of a helper.
     *
     * @return array<string, mixed>
     */
    public static function helper(ShiftHelper $helper): array
    {
        $helper->loadMissing('availabilities', 'preferences');
        $times = [];
        foreach ($helper->availabilities as $free) {
            $times[$free->shift_plan_day_id][] = [$free->starts_minute, $free->ends_minute];
        }

        return [
            'id' => $helper->id,
            'name' => $helper->name,
            'first_name' => explode(' ', $helper->name)[0],
            'department' => $helper->department,
            'max_shifts' => $helper->max_shifts,
            'note' => $helper->note,
            'times' => (object) $times,
            'preferences' => (object) $helper->preferences->mapWithKeys(fn ($preference) => [$preference->shift_id => $preference->level->value])->all(),
            'availability_saved' => $helper->availability_saved_at !== null,
            'preferences_saved' => $helper->preferences_saved_at !== null,
            'link' => HelperLink::url($helper),
            ...self::shifts($helper),
        ];
    }

    /**
     * The own shifts once the plan is published: day, time, place, reinforcement, changed since
     * the assignment, and the co-workers as "Lea S." if the plan shows them (answer F8).
     *
     * @return array{published: bool, shifts: list<array<string, mixed>>, calendar: string|null}
     */
    public static function shifts(ShiftHelper $helper): array
    {
        $plan = $helper->plan;
        if (! $plan->isPublished()) {
            return ['published' => false, 'shifts' => [], 'calendar' => null];
        }
        $assignments = $helper->assignments()->with(['shift.day', 'shift.assignments.helper'])->get()
            ->sortBy(fn ($assignment) => $assignment->shift->startsAt())->values();

        return [
            'published' => true,
            'calendar' => $assignments->isEmpty() ? null : HelperLink::url($helper, 'kalender.ics'),
            'shifts' => $assignments->map(function ($assignment) use ($plan, $helper) {
                $shift = $assignment->shift;
                $position = $shift->assignments->search(fn ($other) => $other->id === $assignment->id);

                return [
                    'id' => $shift->id,
                    'day' => $shift->day->label(),
                    'time' => $shift->timeLabel(),
                    'name' => $shift->name,
                    'description' => $shift->description,
                    'place' => $shift->place,
                    'is_floater' => $shift->is_floater,
                    'reinforcement' => $position !== false && $position >= $shift->capacity,
                    'changed_at' => $shift->times_changed_at && $shift->times_changed_at->gt($assignment->created_at)
                        ? $shift->times_changed_at->format('d.m.Y H:i') : null,
                    'mates' => $plan->show_names
                        ? $shift->assignments->reject(fn ($other) => $other->shift_helper_id === $helper->id)->map(fn ($other) => $other->helper->shortName())->values()->all()
                        : [],
                ];
            })->all(),
        ];
    }

    /**
     * Why times and wishes cannot be changed any more, null while they can. The organizers may
     * always change them for a helper.
     */
    public static function lockReason(ShiftPlan $plan, ?User $user): ?string
    {
        if ($user !== null && $user->can('manageShifts', $plan->event)) {
            return null;
        }

        return match (SignupLink::state($plan)) {
            SignupLink::DEADLINE => 'Die Anmeldung ist geschlossen. Für Änderungen sprich bitte die Orga an.',
            SignupLink::OVER => 'Die Veranstaltung ist vorbei.',
            default => null,
        };
    }
}

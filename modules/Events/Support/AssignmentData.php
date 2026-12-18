<?php

namespace Modules\Events\Support;

use Modules\Events\Enums\AssignmentSource;
use Modules\Events\Enums\ShiftPreferenceLevel;
use Modules\Events\Models\Shift;
use Modules\Events\Models\ShiftAssignment;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;

/**
 * Mode "Einteilen" of the tab "Schichtplan" as json: who is in which shift, open places with the
 * reasons, places of reinforcement, problems, and for one shift the people to choose from
 * (grouped like concept 8.5).
 */
class AssignmentData
{
    public function __construct(private readonly ShiftAssigner $assigner, private readonly HelperMails $mails) {}

    /**
     * @return array<string, mixed>
     */
    public function for(ShiftPlan $plan): array
    {
        $state = new ShiftPlanState($plan);
        // an empty pool draws nobody: only the counts of the open shifts
        $result = $this->assigner->assign($state->shiftRows(), $state->helperRows(), $state->pairs(), 1, $plan->max_shifts_per_day, true, []);
        $loads = $this->loads($state);

        $shifts = [];
        foreach ($state->shifts as $shift) {
            $shifts[$shift->id] = [
                'assigned' => $state->assignmentsIn($shift)->map(function (ShiftAssignment $assignment) use ($state, $shift) {
                    $helper = $state->helpers[$assignment->shift_helper_id];

                    return [
                        'id' => $assignment->id,
                        'helper_id' => $helper->id,
                        'name' => $helper->name,
                        'manual' => $assignment->source === AssignmentSource::Manual,
                        'flag' => $this->flag($state, $helper, $shift),
                    ];
                })->all(),
            ];
        }

        $label = fn (Shift $shift) => ['shift_id' => $shift->id, 'day_id' => $shift->shift_plan_day_id, 'day' => $shift->day->label(), 'name' => $shift->is_floater && ! str_contains(mb_strtolower($shift->name), 'springer') ? "Springer {$shift->name}" : $shift->name, 'starts' => $shift->startsAt()->getTimestamp(), 'time' => $shift->timeLabel()];
        $open = collect($result['open'])->map(fn (array $entry) => [
            ...$label($state->shifts[$entry['shift']]),
            'places' => $entry['places'],
            'capacity' => $state->shifts[$entry['shift']]->capacity,
            'reason' => $this->reason($entry['counts']),
        ])->sortBy('starts')->values()->all();
        $optional = $state->shifts->map(function (Shift $shift) use ($state, $label) {
            $count = $state->assignmentsIn($shift)->count();

            return $count >= $shift->capacity && $shift->openOptionalPlaces($count) > 0
                ? [...$label($shift), 'places' => $shift->openOptionalPlaces($count)] : null;
        })->filter()->sortBy('starts')->values()->all();

        return [
            'published_at' => $plan->published_at?->toIso8601String(),
            'assigned_at' => $plan->assigned_at?->toIso8601String(),
            'seed' => $plan->assignment_seed,
            'max_shifts_per_day' => $plan->max_shifts_per_day,
            'helpers' => $state->helpers->count(),
            'complete' => $state->helpers->whereNotNull('preferences_saved_at')->count(),
            'places' => $state->shifts->sum('capacity'),
            'missing' => array_sum(array_column($open, 'places')),
            'assignments' => $state->assignments->count(),
            'mail_ready' => $this->mails->canSend(),
            'mail_receivers' => $state->helpers->filter(fn (ShiftHelper $helper) => $helper->email && $helper->published_mail_at === null && $state->assignmentsOf($helper)->isNotEmpty())->count(),
            'shifts' => $shifts,
            'open' => $open,
            'optional_open' => $optional,
            'problems' => $this->problems($state, $plan),
            'loads' => $loads,
        ];
    }

    /**
     * People to choose for a shift, grouped: wish, normal, refuses, part of the time, no time,
     * already in an overlapping shift (cannot be chosen).
     *
     * @return list<array{key: string, title: string, options: list<array{value: int, label: string, warn: bool, disabled: bool}>}>
     */
    public function candidates(ShiftPlan $plan, Shift $shift): array
    {
        $state = new ShiftPlanState($plan);
        $shift = $state->shifts[$shift->id];
        $loads = $this->loads($state);
        $groups = ['want' => [], 'normal' => [], 'avoid' => [], 'partial' => [], 'none' => [], 'busy' => []];

        foreach ($state->helpers->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE) as $helper) {
            if ($state->assignmentsIn($shift)->contains('shift_helper_id', $helper->id)) {
                continue;
            }
            $load = $loads[$helper->id] ?? ['count' => 0, 'minutes' => 0];
            $text = $helper->name.' · '.$this->loadText($load['count'], $load['minutes']);
            $clash = $state->assignmentsOf($helper)->map(fn ($assignment) => $state->shifts[$assignment->shift_id])->first(fn (Shift $other) => $state->overlaps($shift, $other));
            if ($clash) {
                $groups['busy'][] = ['value' => $helper->id, 'label' => "{$helper->name} ({$clash->name} {$clash->timeLabel()})", 'warn' => false, 'disabled' => true];

                continue;
            }
            $level = $helper->preferences->firstWhere('shift_id', $shift->id)?->level;
            $group = match (true) {
                ! $helper->covers($shift) => $state->touches($helper, $shift) ? 'partial' : 'none',
                $level === ShiftPreferenceLevel::Avoid => 'avoid',
                $level === ShiftPreferenceLevel::Want => 'want',
                default => 'normal',
            };
            $suffix = match ($group) {
                'avoid' => ' (will nicht)',
                'partial' => ' (nur teilweise Zeit)',
                'none' => $helper->availability_saved_at ? ' (keine Zeit eingetragen)' : ' (Formular nicht fertig)',
                default => '',
            };
            $groups[$group][] = ['value' => $helper->id, 'label' => $text.$suffix, 'warn' => in_array($group, ['avoid', 'partial', 'none'], true), 'disabled' => false];
        }

        $titles = ['want' => 'Will ich haben', 'normal' => 'Normal', 'avoid' => 'Will gar nicht', 'partial' => 'Teilweise Zeit', 'none' => 'Ohne passende Zeit', 'busy' => 'Schon eingeteilt'];

        return collect($groups)->filter()->map(fn (array $options, string $key) => ['key' => $key, 'title' => $titles[$key], 'options' => $options])->values()->all();
    }

    /**
     * @return array<int, array{count: int, minutes: int}>
     */
    private function loads(ShiftPlanState $state): array
    {
        $loads = [];
        foreach ($state->assignments as $assignment) {
            $loads[$assignment->shift_helper_id] ??= ['count' => 0, 'minutes' => 0];
            $loads[$assignment->shift_helper_id]['count']++;
            $loads[$assignment->shift_helper_id]['minutes'] += $state->shifts[$assignment->shift_id]->durationMinutes();
        }

        return $loads;
    }

    private function loadText(int $count, int $minutes): string
    {
        if ($count === 0) {
            return 'noch keine Schicht';
        }
        $hours = rtrim(rtrim(number_format($minutes / 60, 1, ',', ''), '0'), ',');

        return ($count === 1 ? '1 Schicht' : "{$count} Schichten").", {$hours} Std.";
    }

    /**
     * Small mark beside a name in a shift: wish, refuses, no or part of the time.
     */
    private function flag(ShiftPlanState $state, ShiftHelper $helper, Shift $shift): ?string
    {
        if (! $helper->covers($shift)) {
            return $state->touches($helper, $shift) ? 'partial' : 'no_time';
        }

        return match ($helper->preferences->firstWhere('shift_id', $shift->id)?->level) {
            ShiftPreferenceLevel::Want => 'want',
            ShiftPreferenceLevel::Avoid => 'avoid',
            default => null,
        };
    }

    /**
     * One sentence from the counts of an open shift (concept 8.4).
     *
     * @param  array<string, int>  $counts
     */
    private function reason(array $counts): string
    {
        $say = fn (string $key, string $one, string $many) => $counts[$key] ? $counts[$key].' '.($counts[$key] === 1 ? $one : $many) : null;
        $parts = array_filter([
            $say('free', 'könnte noch', 'könnten noch'),
            $say('avoid', 'mit Zeit will nicht', 'mit Zeit wollen nicht'),
            $say('overlap', 'mit Zeit ist zur selben Zeit eingeteilt', 'mit Zeit sind zur selben Zeit eingeteilt'),
            $say('max', 'mit Zeit hat genug Schichten', 'mit Zeit haben genug Schichten'),
            $say('partial', 'hat nur teilweise Zeit', 'haben nur teilweise Zeit'),
            $say('incomplete', 'mit Zeit ist noch nicht fertig', 'mit Zeit sind noch nicht fertig'),
        ]);

        return $parts === [] ? 'Niemand hat zu der Zeit Zeit.' : implode(' · ', $parts);
    }

    /**
     * @return list<array{kind: string, text: string, shift_id: int|null}>
     */
    private function problems(ShiftPlanState $state, ShiftPlan $plan): array
    {
        $problems = [];
        foreach ($state->shifts as $shift) {
            $count = $state->assignmentsIn($shift)->count();
            if ($count > $shift->capacity + $shift->optional_capacity) {
                $problems[] = ['kind' => 'over', 'text' => "{$shift->name} {$shift->day->label()} {$shift->timeLabel()} ist überbesetzt ({$count} statt höchstens ".($shift->capacity + $shift->optional_capacity).').', 'shift_id' => $shift->id];
            }
        }
        foreach ($state->helpers as $helper) {
            $mine = $state->assignmentsOf($helper)->map(fn ($assignment) => $state->shifts[$assignment->shift_id])->values();
            foreach ($mine as $index => $shift) {
                foreach ($mine->slice($index + 1) as $other) {
                    if ($state->overlaps($shift, $other)) {
                        $problems[] = ['kind' => 'overlap', 'text' => "{$helper->name} ist in zwei Schichten zur selben Zeit ({$shift->name} und {$other->name}).", 'shift_id' => $shift->id];
                    }
                }
            }
            if ($plan->assigned_at && $helper->changed_after_assignment) {
                $problems[] = ['kind' => 'changed', 'text' => "{$helper->name} hat nach der Auslosung Zeiten oder Wünsche geändert.", 'shift_id' => null];
            }
            if ($plan->isPublished() && $helper->preferences_saved_at && $mine->isEmpty()) {
                $problems[] = ['kind' => 'late', 'text' => "{$helper->name} ist noch in keiner Schicht.", 'shift_id' => null];
            }
        }

        return $problems;
    }
}

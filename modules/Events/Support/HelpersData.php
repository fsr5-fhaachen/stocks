<?php

namespace Modules\Events\Support;

use App\Models\User;
use App\Support\Settings;
use Modules\Events\Enums\ShiftPreferenceLevel;
use Modules\Events\Models\Event;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;

/**
 * Content of the tab "Helfende": the signup link and the helpers. Without the right to change the
 * plan only the numbers (no names, no addresses).
 */
class HelpersData
{
    public function __construct(private readonly HelperMails $mails, private readonly Settings $settings) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Event $event, User $user): array
    {
        $plan = $event->shiftPlan;
        $canManage = $user->can('manageShifts', $event);
        if ($plan === null) {
            return ['can_manage' => $canManage, 'plan' => null, 'helpers' => [], 'count' => 0];
        }
        $count = $plan->helpers()->count();
        if (! $canManage) {
            return ['can_manage' => false, 'plan' => ['id' => $plan->id], 'helpers' => [], 'count' => $count];
        }

        $helpers = $plan->helpers()->with('availabilities', 'preferences', 'adder')->orderBy('name')->get();

        return [
            'can_manage' => true,
            'count' => $count,
            'plan' => [
                'id' => $plan->id,
                'link' => $this->link($plan),
                'mail_configured' => $this->mails->canSend(),
                'days' => $plan->days()->count(),
            ],
            'departments' => array_values((array) $this->settings->get('events.departments', [])),
            'helpers' => $helpers->map(fn (ShiftHelper $helper) => $this->helper($helper))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function link(ShiftPlan $plan): array
    {
        $state = SignupLink::state($plan);

        return [
            'url' => SignupLink::url($plan),
            'qr' => SignupLink::qr($plan),
            'state' => $state,
            'enabled' => $plan->link_enabled,
            'signup_closes_at' => $plan->signup_closes_at?->toIso8601String(),
            'intro' => $plan->intro,
            'show_names' => $plan->show_names,
            'qr_url' => route('events.helpers.qr', $plan->event_id),
            'poster_url' => route('events.helpers.poster', $plan->event_id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function helper(ShiftHelper $helper): array
    {
        $minutes = $helper->availabilities->sum(fn ($free) => $free->ends_minute - $free->starts_minute);
        $days = $helper->availabilities->pluck('shift_plan_day_id')->unique()->count();

        return [
            'id' => $helper->id,
            'name' => $helper->name,
            'email' => $helper->email,
            'department' => $helper->department,
            'note' => $helper->note,
            'max_shifts' => $helper->max_shifts,
            'times' => $days === 0 ? null : ($days === 1 ? '1 Tag' : "{$days} Tage").', '.$this->hours($minutes),
            'wants' => $helper->preferences->where('level', ShiftPreferenceLevel::Want)->count(),
            'avoids' => $helper->preferences->where('level', ShiftPreferenceLevel::Avoid)->count(),
            'state' => match (true) {
                $helper->availability_saved_at === null => 'times_missing',
                $helper->preferences_saved_at === null => 'wishes_missing',
                default => 'done',
            },
            'added_by' => $helper->adder?->name,
            'created_at' => $helper->created_at->toIso8601String(),
            'link' => HelperLink::url($helper),
        ];
    }

    private function hours(int $minutes): string
    {
        $hours = round($minutes / 60, 1);

        return str_replace('.', ',', (string) $hours).' Std.';
    }
}

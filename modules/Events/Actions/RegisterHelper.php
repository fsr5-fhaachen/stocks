<?php

namespace Modules\Events\Actions;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\HelperNames;

/**
 * Add a helper to a shift plan: signed up through the link, or added by the organizers
 * ("Person nachtragen", then with "added_by"). Runs with the row of the plan locked, so two
 * signups with the same name or the last free place cannot both pass.
 */
class RegisterHelper
{
    /**
     * Helpers per mailbox and plan (somebody signs up friends, but no flood to one address).
     *
     * @var int
     */
    public const PER_MAILBOX = 3;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  array{name: string, email?: string|null, department?: string|null, note?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function handle(ShiftPlan $plan, array $data, ?User $addedBy = null): ShiftHelper
    {
        $name = HelperNames::clean($data['name']);
        $email = filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;

        return DB::transaction(function () use ($plan, $data, $name, $email, $addedBy) {
            $plan = ShiftPlan::lockForUpdate()->findOrFail($plan->id);
            $self = $addedBy === null;

            if ($plan->helpers()->count() >= (int) $this->settings->get('events.max_helpers_per_plan', 500)) {
                throw ValidationException::withMessages(['name' => $self
                    ? 'Die Anmeldung ist voll. Bitte sprich die Orga direkt an.'
                    : 'Der Plan hat schon die höchste Zahl an Helfenden (Einstellungen › Veranstaltungen).']);
            }
            if ($plan->helpers()->where('name_key', HelperNames::key($name))->exists()) {
                throw ValidationException::withMessages(['name' => $self
                    ? 'Dieser Name ist schon angemeldet. Bist du das? Frag die Orga nach deinem Link.'
                    : 'Diesen Namen gibt es in diesem Plan schon.']);
            }
            if ($email !== null) {
                $mailbox = HelperNames::mailbox($email);
                $same = $plan->helpers()->whereNotNull('email')->pluck('email')
                    ->filter(fn (string $other) => HelperNames::mailbox($other) === $mailbox)->count();
                if ($same >= self::PER_MAILBOX) {
                    throw ValidationException::withMessages(['email' => 'Mit dieser E-Mail-Adresse sind schon '.self::PER_MAILBOX.' Personen angemeldet.']);
                }
            }

            $helper = new ShiftHelper([
                'name' => $name,
                'email' => $email,
                'department' => $data['department'] ?? null,
                'note' => $data['note'] ?? null,
            ]);
            $helper->name_key = HelperNames::key($name);
            $helper->shift_plan_id = $plan->id;
            $helper->added_by = $addedBy?->id;
            $helper->privacy_accepted_at = $self ? now() : null;
            $helper->save();

            if ($self && $plan->first_opened_at === null) {
                $plan->forceFill(['first_opened_at' => now()])->saveQuietly();
            }

            return $helper;
        });
    }
}

<?php

namespace Modules\Events\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Events\Models\ShiftHelper;
use Modules\Events\Models\ShiftPlan;
use Modules\Events\Support\HelperMails;

/**
 * "Veröffentlichen": helpers see their shifts on their page, and every assigned person with an
 * address gets the mail with the shifts once (answer F22). The signup link stays open; who signs
 * up later is assigned when it fits (answer F19). "Zurückziehen" hides the shifts again.
 */
class PublishPlan
{
    public function __construct(private readonly HelperMails $mails) {}

    /**
     * @return int mails sent
     */
    public function publish(ShiftPlan $plan, User $user): int
    {
        $plan = DB::transaction(function () use ($plan, $user) {
            $plan = ShiftPlan::lockForUpdate()->findOrFail($plan->id);
            if (! $plan->assignments()->exists()) {
                throw ValidationException::withMessages(['message' => 'Es ist noch niemand eingeteilt.']);
            }
            $plan->forceFill(['published_at' => now(), 'published_by' => $user->id])->save();

            return $plan;
        });

        $sent = 0;
        $plan->helpers()->whereHas('assignments')->whereNull('published_mail_at')->whereNotNull('email')->get()
            ->each(function (ShiftHelper $helper) use (&$sent) {
                $sent += $this->mails->sendShifts($helper) ? 1 : 0;
            });

        return $sent;
    }

    public function withdraw(ShiftPlan $plan): void
    {
        DB::transaction(function () use ($plan) {
            ShiftPlan::lockForUpdate()->findOrFail($plan->id)->forceFill(['published_at' => null, 'published_by' => null])->save();
        });
    }
}

<?php

namespace Modules\Events\Support;

use App\Support\QrCode;
use Carbon\CarbonImmutable;
use Modules\Events\Models\ShiftPlan;

/**
 * The signup link of a shift plan ("Anmeldelink", documentation/EVENTS.md#anmeldung): one link for
 * everybody, /schichten/{plan}/{token}. The token is not stored: HMAC of APP_KEY, plan and version
 * like the borrower page of a loan, so "Neu ausstellen" (version + 1) makes old links and printed
 * codes invalid at once.
 */
class SignupLink
{
    public const OPEN = 'open';

    public const BLOCKED = 'blocked';

    public const DEADLINE = 'deadline';

    public const OVER = 'over';

    public static function token(ShiftPlan $plan): string
    {
        $raw = hash_hmac('sha256', "shift-plan|{$plan->id}|{$plan->link_version}", (string) config('app.key'), true);

        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * Check a token against the current one (timing safe).
     */
    public static function matches(ShiftPlan $plan, string $token): bool
    {
        return hash_equals(self::token($plan), $token);
    }

    public static function url(ShiftPlan $plan): string
    {
        return route('events.signup.show', ['plan' => $plan->id, 'token' => self::token($plan)]);
    }

    /**
     * State of the link: open, blocked by the organizers ("Gesperrt", also before it was ever
     * opened), past the signup deadline, or the last day of the plan is over.
     */
    public static function state(ShiftPlan $plan): string
    {
        if (! $plan->link_enabled) {
            return self::BLOCKED;
        }
        if ($plan->signup_closes_at !== null && $plan->signup_closes_at->isPast()) {
            return self::DEADLINE;
        }
        $end = self::planEnd($plan);

        return $end === null || $end->isPast() ? self::OVER : self::OPEN;
    }

    public static function isOpen(ShiftPlan $plan): bool
    {
        return self::state($plan) === self::OPEN;
    }

    /**
     * End of the window of the last day of the plan, null without days.
     */
    public static function planEnd(ShiftPlan $plan): ?CarbonImmutable
    {
        $last = $plan->days()->reorder('date', 'desc')->first();

        return $last?->at($last->ends_minute);
    }

    /**
     * QR code of the link as inline svg.
     */
    public static function qr(ShiftPlan $plan, int $size = 240): string
    {
        return QrCode::svg(self::url($plan), $size);
    }
}

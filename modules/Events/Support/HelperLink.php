<?php

namespace Modules\Events\Support;

use Modules\Events\Models\ShiftHelper;

/**
 * The personal link of a helper (/schichten/ich/{helper}/{key}): times, wishes and later the own
 * shifts. Independent of the signup link, so it keeps working after "Neu ausstellen" and after the
 * deadline. "Neuer Link" of the organizers raises the version.
 */
class HelperLink
{
    public static function key(ShiftHelper $helper): string
    {
        $raw = hash_hmac('sha256', "shift-helper|{$helper->id}|{$helper->access_version}", (string) config('app.key'), true);

        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function matches(ShiftHelper $helper, string $key): bool
    {
        return hash_equals(self::key($helper), $key);
    }

    /**
     * Address of the own page, optionally of a step ("zeiten", "wuensche").
     */
    public static function url(ShiftHelper $helper, ?string $step = null): string
    {
        $parameters = ['helper' => $helper->id, 'key' => self::key($helper)];

        return match ($step) {
            'zeiten' => route('events.helper.times', $parameters),
            'wuensche' => route('events.helper.wishes', $parameters),
            'kalender.ics' => route('events.helper.calendar', $parameters),
            default => route('events.helper.show', $parameters),
        };
    }

    /**
     * Name of the cookie that remembers the helper of a plan in this browser.
     */
    public static function cookieName(int $planId): string
    {
        return 'shift_helper_'.$planId;
    }
}

<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Spam protection of guest forms without third parties: a hidden field ("website") that people
 * leave empty and a minimum time between loading and sending (the loading time travels signed in
 * the form as "started"). Used by the request form of the catalog and the signup to shift plans.
 */
class SpamGuard
{
    /**
     * Seconds a person needs at least to fill in a form.
     *
     * @var int
     */
    public const MIN_SECONDS = 3;

    /**
     * Value of the field "started" for a form loaded now.
     */
    public static function started(): string
    {
        return Crypt::encryptString((string) now()->getTimestamp());
    }

    /**
     * Check if the hidden field is empty.
     */
    public static function honeypotEmpty(Request $request): bool
    {
        return blank($request->input('website'));
    }

    /**
     * Check the signed loading time against the minimum time; a form older than a day is a copied
     * one (bots reuse the field).
     */
    public static function tookLongEnough(Request $request): bool
    {
        try {
            $time = (int) Crypt::decryptString((string) $request->input('started'));
        } catch (DecryptException) {
            return false;
        }
        $seconds = now()->getTimestamp() - $time;

        return $seconds >= self::MIN_SECONDS && $seconds <= 86400;
    }
}

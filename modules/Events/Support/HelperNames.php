<?php

namespace Modules\Events\Support;

use Normalizer;

/**
 * Names of helpers: one form for storing (NFC, spaces joined) and a key to compare them, so
 * "Lea  Schmitz" and "lea schmitz" are the same person (answer F18: equal names are not allowed).
 */
class HelperNames
{
    public static function clean(string $name): string
    {
        if (class_exists(Normalizer::class)) {
            $name = Normalizer::normalize($name, Normalizer::FORM_C) ?: $name;
        }

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public static function key(string $name): string
    {
        return mb_strtolower(self::clean($name));
    }

    /**
     * Check for control characters (line breaks end up in calendar files and pdfs).
     */
    public static function hasControlCharacters(string $text): bool
    {
        return preg_match('/[\p{Cc}\p{Cf}]/u', $text) === 1;
    }

    /**
     * The mailbox of an address for the limit per plan: "Anna.Muster+1@example.com" →
     * "annamuster@example.com" (as the catalog does).
     */
    public static function mailbox(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', mb_strtolower(trim($email)), 2), 2, '');

        return str_replace('.', '', explode('+', $local)[0]).'@'.$domain;
    }
}

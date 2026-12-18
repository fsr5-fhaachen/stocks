<?php

namespace App\Support\Notifications;

/**
 * Text of guests in mails. Mails are written in Markdown, so a name like
 * "[Konto sichern](https://…)" would become a link in a real mail of the organization; every
 * Markdown sign is escaped with a backslash (shown as the sign itself); "<" and ">" are escaped
 * as html by the mail view.
 */
class MailText
{
    public static function escape(?string $text): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~])/', '\\\\$1', trim(preg_replace('/\s+/', ' ', (string) $text)));
    }
}

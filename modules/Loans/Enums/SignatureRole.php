<?php

namespace Modules\Loans\Enums;

/**
 * Who signed: at the issue the responsible person and the issuer of the organization, at the
 * return the person giving back and the member receiving.
 */
enum SignatureRole: string
{
    case Responsible = 'responsible';
    case Issuer = 'issuer';
    case Returner = 'returner';
    case Receiver = 'receiver';

    public function label(): string
    {
        return match ($this) {
            self::Responsible => 'Verantwortliche Person',
            self::Issuer => 'Für den Verleiher',
            self::Returner => 'Rückgabe durch',
            self::Receiver => 'Angenommen von',
        };
    }

    /**
     * Message under the signature field of this role while its signature is missing. The issuer and
     * the receiver are always the signed in member, so their message speaks to them.
     */
    public function missingMessage(): string
    {
        return match ($this) {
            self::Responsible => 'Hier fehlt die Unterschrift der verantwortlichen Person.',
            self::Issuer => 'Hier fehlt deine Unterschrift.',
            self::Returner => 'Hier fehlt die Unterschrift der Person, die zurückgibt.',
            self::Receiver => 'Hier fehlt deine Unterschrift.',
        };
    }
}

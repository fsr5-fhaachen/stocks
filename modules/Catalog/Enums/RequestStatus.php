<?php

namespace Modules\Catalog\Enums;

/**
 * Status of a request: sent but the e-mail not confirmed yet, open for the members, accepted (a
 * draft loan was made from it) or declined.
 */
enum RequestStatus: string
{
    case Unconfirmed = 'unconfirmed';
    case Open = 'open';
    case Accepted = 'accepted';
    case Declined = 'declined';

    /**
     * German name.
     */
    public function label(): string
    {
        return match ($this) {
            self::Unconfirmed => 'Unbestätigt',
            self::Open => 'Offen',
            self::Accepted => 'Angenommen',
            self::Declined => 'Abgelehnt',
        };
    }

    /**
     * Variant of the badge (components/ui/Badge.vue).
     */
    public function variant(): string
    {
        return match ($this) {
            self::Unconfirmed => 'neutral',
            self::Open => 'warning',
            self::Accepted => 'success',
            self::Declined => 'danger',
        };
    }
}

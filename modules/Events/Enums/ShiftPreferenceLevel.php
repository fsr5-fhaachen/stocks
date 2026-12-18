<?php

namespace Modules\Events\Enums;

/**
 * Wish of a helper for a shift. "Normal" is the default and is not stored.
 */
enum ShiftPreferenceLevel: int
{
    case Avoid = -1;
    case Normal = 0;
    case Want = 1;

    public function label(): string
    {
        return match ($this) {
            self::Avoid => 'Will gar nicht',
            self::Normal => 'Normal',
            self::Want => 'Will ich haben',
        };
    }

    public function icon(): ?string
    {
        return match ($this) {
            self::Avoid => 'thumbs-down',
            self::Normal => null,
            self::Want => 'thumbs-up',
        };
    }
}

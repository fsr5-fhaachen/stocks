<?php

namespace Modules\Events\Enums;

/**
 * How a helper got into a shift: by the draw ("Auslosen", replaced by the next draw) or by hand
 * (stays when drawing again).
 */
enum AssignmentSource: string
{
    case Auto = 'auto';
    case Manual = 'manual';
}

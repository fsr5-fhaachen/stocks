<?php

namespace Modules\Events\Contracts;

use Modules\Events\Models\Event;

/**
 * Another module that keeps an event from being deleted while it hangs something on it.
 */
interface EventUsageProvider
{
    /**
     * Why the event cannot be deleted, e.g. "Die Veranstaltung hat Buchungen.", or null.
     */
    public function blocksDeletion(Event $event): ?string;
}

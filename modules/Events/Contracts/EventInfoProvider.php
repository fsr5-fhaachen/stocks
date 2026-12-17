<?php

namespace Modules\Events\Contracts;

use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Events\Models\Event;

/**
 * What another module says about events: short badges in the list ("3 Buchungen") and facts on
 * the overview of an event ("Material: 2 Eigenbedarf, 1 Buchung").
 */
interface EventInfoProvider
{
    /**
     * Badges per event id for the list.
     *
     * @param  Collection<int, Event>  $events
     * @return array<int, list<array{text: string, variant: string}>>
     */
    public function badges(Collection $events, User $user): array;

    /**
     * Facts for the overview of one event.
     *
     * @return list<array{label: string, text: string, href: string|null}>
     */
    public function facts(Event $event, User $user): array;
}

<?php

namespace Modules\Events\Policies;

use App\Models\User;
use Modules\Events\Models\Event;

/**
 * Who may do what with an event: "events.manage" everything, the organizing team (with
 * "events.create") its own events, everybody with "events.view" looks. The shift plan has its own
 * permission "events.shifts.manage"; the organizing team changes the plan of its own event too.
 */
class EventPolicy
{
    public function view(User $user, Event $event): bool
    {
        return $user->can('events.view');
    }

    public function update(User $user, Event $event): bool
    {
        return $user->can('events.manage') || $this->isOwnTeam($user, $event);
    }

    /**
     * Change the shift plan: days, shifts, columns (later also helpers and assignments).
     */
    public function manageShifts(User $user, Event $event): bool
    {
        return $user->can('events.shifts.manage') || $this->isOwnTeam($user, $event);
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    private function isOwnTeam(User $user, Event $event): bool
    {
        return $user->can('events.create') && ($event->created_by === $user->id || $event->isOrganizer($user));
    }
}

<?php

namespace Modules\Events\Policies;

use App\Models\User;
use Modules\Events\Models\Event;

/**
 * Who may do what with an event: "events.manage" everything, the organizing team (with
 * "events.create") its own events, everybody with "events.view" looks.
 */
class EventPolicy
{
    public function view(User $user, Event $event): bool
    {
        return $user->can('events.view');
    }

    public function update(User $user, Event $event): bool
    {
        return $user->can('events.manage') || ($user->can('events.create') && ($event->created_by === $user->id || $event->isOrganizer($user)));
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }
}

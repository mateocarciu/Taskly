<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    /**
     * Determine whether the user can view the event details.
     */
    public function view(User $user, Event $event): bool
    {
        return $this->canAccessEventTeam($user, $event);
    }

    /**
     * Determine whether the user can update the event.
     */
    public function update(User $user, Event $event): bool
    {
        return $this->isOrganizer($user, $event);
    }

    /**
     * Deleting hides the event from the organizer's calendar; it is only removed for good once no attendee still sees it.
     */
    public function delete(User $user, Event $event): bool
    {
        return $this->isOrganizer($user, $event);
    }

    /**
     * Determine whether the user can answer the event invitation.
     */
    public function respond(User $user, Event $event): bool
    {
        return $this->canAccessEventTeam($user, $event);
    }

    /**
     * Determine whether the user can join the event's video room.
     */
    public function room(User $user, Event $event): bool
    {
        return $this->canAccessEventTeam($user, $event) && $event->has_video;
    }

    private function canAccessEventTeam(User $user, Event $event): bool
    {
        return $event->calendar?->team_id !== null
            && $user->canAccessTeam($event->calendar->team_id);
    }

    private function isOrganizer(User $user, Event $event): bool
    {
        return $user->id === $event->organizer_id;
    }
}

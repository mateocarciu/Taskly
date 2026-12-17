<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    /**
     * Only participants can view a conversation.
     */
    public function view(User $user, Conversation $conversation): bool
    {
        return $this->isParticipant($user, $conversation);
    }

    /**
     * Only participants can send messages in a conversation.
     */
    public function sendMessage(User $user, Conversation $conversation): bool
    {
        return $this->isParticipant($user, $conversation);
    }

    /**
     * Only owners and admins create channels.
     */
    public function createChannel(User $user): bool
    {
        return $user->isPrivileged();
    }

    /**
     * Any group participant can invite. Only owners and admins invite to a private channel;
     * a public channel's members are its team, and direct conversations never grow.
     */
    public function addParticipant(User $user, Conversation $conversation): bool
    {
        return match ($conversation->type) {
            'group' => $this->isParticipant($user, $conversation),
            'channel' => $this->managesPrivateChannel($user, $conversation),
            default => false,
        };
    }

    /**
     * Groups can be left. Of channels, only private ones can, and not by owners and admins,
     * who belong to every channel: a public channel's members are its team.
     */
    public function leave(User $user, Conversation $conversation): bool
    {
        return match ($conversation->type) {
            'group' => $this->isParticipant($user, $conversation),
            'channel' => $conversation->is_private && ! $user->isPrivileged() && $this->isParticipant($user, $conversation),
            default => false,
        };
    }

    /**
     * A group's admin removes its other members, but not fellow admins. Owners and admins
     * remove members from a private channel, but not each other, since they belong to
     * every channel.
     */
    public function removeParticipant(User $user, Conversation $conversation, User $member): bool
    {
        if ($user->is($member) || ! $this->isParticipant($member, $conversation)) {
            return false;
        }

        return match ($conversation->type) {
            'group' => $this->isGroupAdmin($user, $conversation) && ! $this->isGroupAdmin($member, $conversation),
            'channel' => $this->managesPrivateChannel($user, $conversation) && ! $member->isPrivileged(),
            default => false,
        };
    }

    private function isParticipant(User $user, Conversation $conversation): bool
    {
        return $conversation->participants()
            ->where('user_id', $user->id)
            ->exists();
    }

    private function managesPrivateChannel(User $user, Conversation $conversation): bool
    {
        return $conversation->is_private && $user->isPrivileged() && $this->isParticipant($user, $conversation);
    }

    /**
     * A group's admin rights come from the participant role: the creator is made an admin
     * participant on creation, and loses those rights once they leave (created_by may also
     * be null after the creator's account is deleted).
     */
    private function isGroupAdmin(User $user, Conversation $conversation): bool
    {
        return $conversation->participants()
            ->where('user_id', $user->id)
            ->where('role', 'admin')
            ->exists();
    }
}

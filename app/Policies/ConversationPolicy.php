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
     * Any group participant can invite; in a channel only admins can. Direct
     * conversations never take new participants.
     */
    public function addParticipant(User $user, Conversation $conversation): bool
    {
        return match ($conversation->type) {
            'direct' => false,
            'group' => $this->isParticipant($user, $conversation),
            default => $this->isConversationAdmin($user, $conversation),
        };
    }

    /**
     * Participants can leave groups and channels, but not direct conversations.
     */
    public function leave(User $user, Conversation $conversation): bool
    {
        return $conversation->type !== 'direct' && $this->isParticipant($user, $conversation);
    }

    private function isParticipant(User $user, Conversation $conversation): bool
    {
        return $conversation->participants()
            ->where('user_id', $user->id)
            ->exists();
    }

    /**
     * Admin rights come from the participant role only: the creator is made an admin
     * participant on creation, and loses those rights once they leave (created_by may
     * also be null after the creator's account is deleted).
     */
    private function isConversationAdmin(User $user, Conversation $conversation): bool
    {
        return $conversation->participants()
            ->where('user_id', $user->id)
            ->where('role', 'admin')
            ->exists();
    }
}

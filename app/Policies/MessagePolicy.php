<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;

class MessagePolicy
{
    /**
     * Only the author can edit, and never a system or deleted message.
     */
    public function update(User $user, Message $message): bool
    {
        return $user->id === $message->user_id && $this->isActiveUserMessage($message);
    }

    /**
     * The author can delete their message. In groups and channels, conversation admins
     * can also moderate other members' messages; direct conversations have no admin,
     * so only the author can delete there.
     */
    public function delete(User $user, Message $message): bool
    {
        if (! $this->isActiveUserMessage($message)) {
            return false;
        }

        if ($user->id === $message->user_id) {
            return true;
        }

        if ($message->conversation->type === 'direct') {
            return false;
        }

        return $message->conversation->participants()
            ->where('user_id', $user->id)
            ->where('role', 'admin')
            ->exists();
    }

    /**
     * Participants can react to any message except system and deleted ones.
     */
    public function react(User $user, Message $message): bool
    {
        if (! $this->isActiveUserMessage($message)) {
            return false;
        }

        return $message->conversation->participants()
            ->where('user_id', $user->id)
            ->exists();
    }

    private function isActiveUserMessage(Message $message): bool
    {
        return $message->type !== 'system' && ! $message->trashed();
    }
}

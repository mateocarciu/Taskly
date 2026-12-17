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
     * The author can delete their message. A group's admins moderate its messages, and
     * owners and admins moderate every channel; direct conversations have no moderator.
     */
    public function delete(User $user, Message $message): bool
    {
        if (! $this->isActiveUserMessage($message)) {
            return false;
        }

        if ($user->id === $message->user_id) {
            return true;
        }

        $conversation = $message->conversation;

        return match ($conversation->type) {
            'group' => $conversation->participants()
                ->where('user_id', $user->id)
                ->where('role', 'admin')
                ->exists(),
            'channel' => $user->isPrivileged() && $conversation->participants()
                ->where('user_id', $user->id)
                ->exists(),
            default => false,
        };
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

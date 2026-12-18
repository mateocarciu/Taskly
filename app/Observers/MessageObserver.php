<?php

namespace App\Observers;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;

class MessageObserver
{
    /**
     * Moves the conversation's activity forward, never back, so the sidebar can be
     * paginated by it. Bypasses Eloquent so the conversation's updated_at is untouched.
     */
    public function created(Message $message): void
    {
        Conversation::query()
            ->whereKey($message->conversation_id)
            ->where(fn (Builder $query) => $query
                ->whereNull('last_activity_at')
                ->orWhere('last_activity_at', '<', $message->created_at))
            ->toBase()
            ->update(['last_activity_at' => $message->created_at]);
    }
}

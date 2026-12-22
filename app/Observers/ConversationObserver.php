<?php

namespace App\Observers;

use App\Models\Conversation;

class ConversationObserver
{
    /**
     * A conversation without messages sorts by when it was created.
     */
    public function creating(Conversation $conversation): void
    {
        $conversation->last_activity_at ??= $conversation->freshTimestamp();
    }
}

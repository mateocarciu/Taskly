<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. Given a channel name and a callback, the callback
| will be called when an event is broadcast to that channel.
|
*/

/**
 * User private channel (notifications, sidebar activity and unread counters, read
 * markers, contacts' presence). Holding it is also what makes the user online
 * (PresenceService): only they may join it, which the snapshot and broadcasts rely on.
 */
Broadcast::channel('user.{userId}', function (User $user, int $userId): bool {
    return (int) $user->id === (int) $userId;
});

/**
 * Conversation private channel (messages, typing, reactions, read receipts).
 */
Broadcast::channel('conversation.{conversationId}', function (User $user, int $conversationId): bool {
    return $user->conversations()
        ->where('conversations.id', $conversationId)
        ->exists();
});

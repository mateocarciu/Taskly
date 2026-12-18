<?php

namespace App\Events;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the reader's own channel, so their other tabs and devices clear the
 * conversation's unread badge, and to the conversation's channel when it shows read
 * receipts (Conversation::hasReadReceipts()), so the other participants see who read
 * what. In a direct message it also goes to the peer's own channel, so their sidebar
 * shows 'Seen' while the conversation is not open. Broadcast right away rather than
 * queued: all of them should follow the reading, not whenever the queue worker gets
 * to it.
 */
class ConversationRead implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public Conversation $conversation,
        public User $reader,
        public int $lastReadMessageId,
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('user.'.$this->reader->id)];

        if ($this->conversation->hasReadReceipts()) {
            $channels[] = new PrivateChannel('conversation.'.$this->conversation->id);
        }

        $peerId = $this->directPeerId();
        if ($peerId !== null) {
            $channels[] = new PrivateChannel('user.'.$peerId);
        }

        return $channels;
    }

    /**
     * Null outside direct messages, and once the peer's account is deleted.
     */
    private function directPeerId(): ?int
    {
        if ($this->conversation->type !== 'direct') {
            return null;
        }

        return $this->conversation->participants()
            ->where('user_id', '!=', $this->reader->id)
            ->value('user_id');
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'conversation.read';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array{conversation_id: int, user_id: int, user_name: string, last_read_message_id: int}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'user_id' => $this->reader->id,
            'user_name' => $this->reader->name,
            'last_read_message_id' => $this->lastReadMessageId,
        ];
    }
}

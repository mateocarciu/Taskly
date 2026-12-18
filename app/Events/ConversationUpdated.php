<?php

namespace App\Events;

use App\Http\Resources\MessageResource;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ConversationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  list<int>  $recipientIds
     * @param  'created'|'updated'|'deleted'  $kind  What happened to $latestMessage.
     */
    public function __construct(
        public int $conversationId,
        public Message $latestMessage,
        public array $recipientIds,
        public string $kind = 'created',
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(
            fn (int $userId) => new PrivateChannel('user.'.$userId),
            $this->recipientIds
        );
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->latestMessage->loadMissing(['user:id,name', 'attachments']);

        return [
            'conversation_id' => $this->conversationId,
            'kind' => $this->kind,
            'sender_id' => $this->latestMessage->user_id,
            'latest_message' => MessageResource::make($this->latestMessage)->resolve(),
        ];
    }
}

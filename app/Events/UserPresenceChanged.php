<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the user channels of the contacts who are online (PresenceService), so they
 * see an arrival or a departure as it happens. It carries no more than a presence
 * snapshot shows them: last seen is rounded down to the minute, and null on an arrival
 * or a deletion. The user's own channel gets their arrival too, to refresh its snapshot.
 */
class UserPresenceChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  list<int>  $recipientIds
     */
    public function __construct(
        public int $userId,
        public bool $online,
        public ?string $lastSeenAt,
        public array $recipientIds,
    ) {}

    /**
     * Get the channels the event should broadcast on.
     *
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return array_map(
            fn (int $recipientId) => new PrivateChannel('user.'.$recipientId),
            $this->recipientIds,
        );
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'presence.changed';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array{user_id: int, online: bool, last_seen_at: string|null}
     */
    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->userId,
            'online' => $this->online,
            'last_seen_at' => $this->lastSeenAt,
        ];
    }
}

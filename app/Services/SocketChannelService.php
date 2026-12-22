<?php

namespace App\Services;

use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Facades\Broadcast;
use Pusher\Pusher;
use RuntimeException;

/**
 * Who holds a socket on Reverb, asked through its HTTP API: unlike the channel events
 * one Reverb process sees, the API aggregates every node when Reverb is scaled out.
 * Every call can throw when Reverb is unreachable.
 */
class SocketChannelService
{
    /** The user's private channel, `user.{id}` (routes/channels.php), as Reverb names it. */
    private const USER_CHANNEL_PATTERN = '/^private-user\.(\d+)$/';

    private const USER_CHANNEL_PREFIX = 'private-user.';

    /**
     * The user whose private channel this is, or null for any other channel.
     */
    public static function userIdFromChannel(string $channelName): ?int
    {
        return preg_match(self::USER_CHANNEL_PATTERN, $channelName, $matches) === 1
            ? (int) $matches[1]
            : null;
    }

    public function isUserConnected(int $userId): bool
    {
        return (bool) ($this->pusher()->getChannelInfo(self::USER_CHANNEL_PREFIX.$userId)->occupied ?? false);
    }

    /**
     * @return list<int>
     */
    public function connectedUserIds(): array
    {
        $channels = $this->pusher()->get('/channels', ['filter_by_prefix' => self::USER_CHANNEL_PREFIX], true)['channels'] ?? [];

        return collect(array_keys($channels))
            ->map(fn (string $channelName): ?int => self::userIdFromChannel($channelName))
            ->filter()
            ->values()
            ->all();
    }

    private function pusher(): Pusher
    {
        $broadcaster = Broadcast::connection('reverb');

        if (! $broadcaster instanceof PusherBroadcaster) {
            throw new RuntimeException('The reverb broadcast connection must use the reverb driver.');
        }

        return $broadcaster->getPusher();
    }
}

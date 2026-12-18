<?php

namespace App\Listeners;

use App\Jobs\AnnouncePresenceDeparture;
use App\Jobs\RecordPresenceArrival;
use App\Services\PresenceService;
use App\Services\SocketChannelService;
use Carbon\CarbonImmutable;
use Laravel\Reverb\Events\ChannelCreated;
use Laravel\Reverb\Events\ChannelRemoved;

/**
 * Turns the opening and closing of a user's private channel into presence. Runs inside
 * Reverb's event loop, which every socket waits on: it only queues a job carrying an id.
 * Reverb fires these events per node, for the first connection in and the last one out.
 */
class TrackSocketPresence
{
    public function handleChannelCreated(ChannelCreated $event): void
    {
        $userId = SocketChannelService::userIdFromChannel($event->channel->name());

        if ($userId !== null) {
            RecordPresenceArrival::dispatch($userId);
        }
    }

    public function handleChannelRemoved(ChannelRemoved $event): void
    {
        $userId = SocketChannelService::userIdFromChannel($event->channel->name());

        if ($userId === null) {
            return;
        }

        $disconnectedAt = CarbonImmutable::now();

        AnnouncePresenceDeparture::dispatch($userId, $disconnectedAt)
            ->delay($disconnectedAt->addSeconds(PresenceService::DEPARTURE_GRACE_SECONDS));
    }
}

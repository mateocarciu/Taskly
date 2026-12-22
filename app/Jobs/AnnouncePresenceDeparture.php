<?php

namespace App\Jobs;

use App\Services\PresenceService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Dispatched when the user's channel closed, delayed by PresenceService::DEPARTURE_GRACE_SECONDS:
 * only then is it known whether a reload, or another tab or device, kept the user online.
 */
class AnnouncePresenceDeparture implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $userId,
        public CarbonImmutable $disconnectedAt,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(PresenceService $presence): void
    {
        $presence->depart($this->userId, $this->disconnectedAt);
    }
}

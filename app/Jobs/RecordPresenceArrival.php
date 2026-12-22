<?php

namespace App\Jobs;

use App\Services\PresenceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Dispatched when the user's channel opened, so Reverb's event loop never waits on the
 * database or on its own HTTP API.
 */
class RecordPresenceArrival implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $userId) {}

    /**
     * Execute the job.
     */
    public function handle(PresenceService $presence): void
    {
        $presence->arrive($this->userId);
    }
}

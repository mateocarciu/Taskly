<?php

use App\Services\PresenceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn (PresenceService $presence) => $presence->reconcile())
    ->name('presence:reconcile')
    ->everyMinute()
    ->withoutOverlapping(2);

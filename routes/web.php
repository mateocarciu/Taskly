<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Welcome'))->name('home');

Route::get('dashboard', DashboardController::class)
    ->middleware(['auth', 'verified', 'hasTeam'])
    ->name('dashboard');

require __DIR__.'/settings.php';
require __DIR__.'/tags.php';
require __DIR__.'/teams.php';
require __DIR__.'/tasks.php';
require __DIR__.'/calendar.php';
require __DIR__.'/notifications.php';
require __DIR__.'/chat.php';
require __DIR__.'/users.php';

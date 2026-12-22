<?php

use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'hasTeam'])->group(function () {
    Route::get('users', [UserController::class, 'index'])->name('users.index');
});

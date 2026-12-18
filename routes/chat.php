<?php

use App\Http\Controllers\Api\ConversationController as ApiConversationController;
use App\Http\Controllers\Api\ConversationParticipantController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\PresenceController;
use App\Http\Controllers\ConversationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'hasTeam'])->group(function () {
    Route::controller(ConversationController::class)->group(function () {
        Route::get('chat', 'index')->name('chat.index');
        Route::get('chat/{conversation}', 'show')->name('chat.show');
        Route::post('conversations', 'store')->name('conversations.store');
        Route::post('conversations/{conversation}/participants', 'addParticipants')->name('conversations.participants.store');
        Route::delete('conversations/{conversation}/participants/{member}', 'removeParticipant')->name('conversations.participants.destroy');
        Route::delete('conversations/{conversation}/leave', 'leave')->name('conversations.leave');
    });

    Route::controller(ApiConversationController::class)->group(function () {
        Route::get('conversations/direct', 'direct')->name('conversations.direct');
        Route::get('conversations/direct/unread', 'directUnread')->name('conversations.direct.unread');
        Route::get('conversations/channels', 'channels')->name('conversations.channels');
        Route::get('conversations/{conversation}', 'show')->whereNumber('conversation')->name('conversations.show');
        Route::put('conversations/{conversation}/mute', 'mute')->name('conversations.mute');
    });

    Route::get('conversations/{conversation}/participants', [ConversationParticipantController::class, 'index'])
        ->name('conversations.participants.index');

    Route::prefix('conversations/{conversation}')
        ->scopeBindings()
        ->controller(MessageController::class)
        ->group(function () {
            Route::get('messages', 'index')->name('conversations.messages.index');
            Route::post('messages', 'store')->name('conversations.messages.store');
            Route::put('messages/{message}', 'update')->name('conversations.messages.update');
            Route::delete('messages/{message}', 'destroy')->name('conversations.messages.destroy');
            Route::post('messages/{message}/react', 'react')->name('conversations.messages.react');
            Route::post('typing', 'typing')->name('conversations.typing');
            Route::post('read', 'read')->name('conversations.read');
        });

    Route::post('presence/snapshot', [PresenceController::class, 'snapshot'])
        ->middleware('throttle:presence')
        ->name('presence.snapshot');
});

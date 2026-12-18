<?php

use App\Http\Controllers\AdvancedAiController as AI;
use App\Http\Controllers\AdvancedPlatformController as Platform;
use App\Http\Controllers\DocumentImportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/user/advanced-preferences', [Platform::class, 'preferences']);
    Route::patch('/user/advanced-preferences', [Platform::class, 'savePreferences']);
    Route::post('/invitations/accept', [Platform::class, 'accept'])->middleware('throttle:10,1');
    Route::prefix('organizations/{organization}/advanced')->group(function () {
        Route::get('/chats', [AI::class, 'index']);
        Route::post('/chats', [AI::class, 'store'])->middleware('throttle:20,1');
        Route::get('/chats/{chat}', [AI::class, 'show'])->whereNumber('chat');
        Route::patch('/chats/{chat}', [AI::class, 'rename'])->whereNumber('chat');
        Route::delete('/chats/{chat}', [AI::class, 'destroy'])->whereNumber('chat');
        Route::post('/chats/{chat}/send', [AI::class, 'send'])->whereNumber('chat')
            ->middleware('throttle:5,1');
        Route::patch('/chats/{chat}/turns/{turn}/feedback', [AI::class, 'feedback'])
            ->whereNumber(['chat', 'turn']);
        Route::get('/summaries', [AI::class, 'summaries']);
        Route::post('/summaries', [AI::class, 'summarize'])->middleware('throttle:5,1');
        Route::get('/invitations', [Platform::class, 'invitations']);
        Route::post('/invitations', [Platform::class, 'invite'])->middleware('throttle:5,1');
        Route::delete('/invitations/{invitation}', [Platform::class, 'revoke'])
            ->whereNumber('invitation');
        Route::get('/notifications', [Platform::class, 'notifications']);
        Route::patch('/notifications/read', [Platform::class, 'markRead']);
        Route::get('/audit', [Platform::class, 'audit']);
        Route::get('/analytics', [Platform::class, 'analytics']);
        Route::get('/documents-page', [Platform::class, 'documentsPage']);
        Route::get('/import/status', [DocumentImportController::class, 'status']);
        Route::post('/import', [DocumentImportController::class, 'store'])
            ->middleware('throttle:5,1');
    });
});

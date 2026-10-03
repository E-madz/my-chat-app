<?php

use App\Http\Controllers\Panel;
use App\Http\Controllers\Widget;
use Illuminate\Support\Facades\Route;

// Mounted under /api/v1 (see bootstrap/app.php).

Route::prefix('widget')->group(function () {
    Route::post('session', [Widget\SessionController::class, 'store']);

    Route::middleware('auth:widget')->group(function () {
        Route::get('conversation', [Widget\ConversationController::class, 'show']);
        Route::post('messages', [Widget\MessageController::class, 'store']);
    });
});

Route::prefix('panel')->middleware('auth:panel')->group(function () {
    Route::get('me', [Panel\MeController::class, 'show']);
    Route::get('conversations', [Panel\ConversationController::class, 'index']);
    Route::get('conversations/{conversation}/messages', [Panel\MessageController::class, 'index']);
    Route::post('conversations/{conversation}/messages', [Panel\MessageController::class, 'store']);
});

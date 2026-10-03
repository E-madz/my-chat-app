<?php

use App\Http\Controllers\Panel;
use App\Http\Controllers\Widget;
use Illuminate\Support\Facades\Route;

// Mounted under /api/v1 (see bootstrap/app.php).
//
// Widget middleware order matters: identify the visitor (401), check the origin against
// the visitor's site (403), record activity, then rate limit per route (429).

Route::prefix('widget')->group(function () {
    Route::post('session', [Widget\SessionController::class, 'store'])
        ->middleware(['throttle:widget-session', 'widget.origin']);

    Route::middleware(['auth:widget', 'widget.origin', 'widget.touch'])->group(function () {
        Route::get('conversation', [Widget\ConversationController::class, 'show'])
            ->middleware('throttle:widget-read');
        Route::post('messages', [Widget\MessageController::class, 'store'])
            ->middleware('throttle:widget-messages');
        Route::patch('visitor', [Widget\VisitorController::class, 'update'])
            ->middleware('throttle:widget-profile');
    });
});

Route::prefix('panel')->middleware(['auth:panel', 'throttle:panel'])->group(function () {
    Route::get('me', [Panel\MeController::class, 'show']);
    Route::get('conversations', [Panel\ConversationController::class, 'index']);
    Route::get('conversations/{conversation}/messages', [Panel\MessageController::class, 'index']);
    Route::post('conversations/{conversation}/messages', [Panel\MessageController::class, 'store']);
});

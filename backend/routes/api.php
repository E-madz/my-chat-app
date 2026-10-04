<?php

use App\Http\Controllers\Auth;
use App\Http\Controllers\Panel;
use App\Http\Controllers\Widget;
use Illuminate\Support\Facades\Route;

// Mounted under /api/v1 (see bootstrap/app.php).
//
// Widget middleware order matters: identify the visitor (401), check the origin against
// the visitor's site (403), record activity, then rate limit per route (429).
//
// Every authenticated operator route carries `panel.workspace`, which confines the request to the
// member's workspace. tests/Feature/Tenancy/RouteGuardTest fails if one is missing.

Route::prefix('widget')->group(function () {
    Route::post('session', [Widget\SessionController::class, 'store'])
        ->middleware(['throttle:widget-session', 'widget.origin']);

    Route::middleware(['auth:widget', 'widget.origin', 'widget.touch'])->group(function () {
        Route::get('conversation', [Widget\ConversationController::class, 'show'])
            ->middleware('throttle:widget-read');
        Route::post('messages', [Widget\MessageController::class, 'store'])
            ->middleware('throttle:widget-messages');
        Route::get('messages', [Widget\MessageController::class, 'index'])
            ->middleware('throttle:widget-read');
        Route::post('read', [Widget\ConversationController::class, 'read'])
            ->middleware('throttle:widget-read');
        Route::patch('visitor', [Widget\VisitorController::class, 'update'])
            ->middleware('throttle:widget-profile');
    });
});

Route::prefix('auth')->group(function () {
    Route::post('login', [Auth\LoginController::class, 'store'])->middleware('throttle:auth-login');

    Route::middleware(['auth:panel', 'panel.workspace'])->group(function () {
        Route::get('me', [Auth\MeController::class, 'show']);
        Route::post('logout', [Auth\LogoutController::class, 'destroy']);
        Route::put('password', [Auth\PasswordController::class, 'update'])->middleware('throttle:auth-password');
    });
});

Route::prefix('panel')->middleware(['auth:panel', 'panel.workspace', 'throttle:panel'])->group(function () {
    Route::get('conversations', [Panel\ConversationController::class, 'index']);
    Route::post('conversations/{conversation}/close', [Panel\ConversationController::class, 'close']);
    Route::post('conversations/{conversation}/reopen', [Panel\ConversationController::class, 'reopen']);
    Route::post('conversations/{conversation}/read', [Panel\ConversationController::class, 'read']);
    Route::get('conversations/{conversation}/messages', [Panel\MessageController::class, 'index']);
    Route::post('conversations/{conversation}/messages', [Panel\MessageController::class, 'store']);

    Route::get('members', [Panel\MemberController::class, 'index']);
    Route::post('members', [Panel\MemberController::class, 'store']);
    Route::patch('members/{member}', [Panel\MemberController::class, 'update']);
    Route::delete('members/{member}', [Panel\MemberController::class, 'destroy']);

    Route::get('sites', [Panel\SiteController::class, 'index']);
    Route::post('sites', [Panel\SiteController::class, 'store']);
    Route::patch('sites/{site}', [Panel\SiteController::class, 'update']);
    Route::delete('sites/{site}', [Panel\SiteController::class, 'destroy']);
});

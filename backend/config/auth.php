<?php

use App\Models\Visitor;
use App\Models\WorkspaceMember;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This is a stateless, token-only API: there is no session guard. Every
    | request is authenticated by one of the request guards below.
    |
    */

    'defaults' => [
        'guard' => 'panel',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | panel  - a workspace member (operator panel), authenticated by a Sanctum
    |          bearer token issued at login.
    | widget - an anonymous visitor identified by the token issued to the widget.
    |
    | The widget driver is registered in AppServiceProvider via Auth::viaRequest().
    |
    */

    'guards' => [
        'panel' => [
            'driver' => 'sanctum',
            'provider' => 'workspace_members',
        ],
        'widget' => [
            'driver' => 'visitor-token',
            'provider' => 'visitors',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    */

    'providers' => [
        'workspace_members' => [
            'driver' => 'eloquent',
            'model' => WorkspaceMember::class,
        ],
        'visitors' => [
            'driver' => 'eloquent',
            'model' => Visitor::class,
        ],
    ],

];

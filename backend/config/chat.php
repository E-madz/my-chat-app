<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Panel dev token (slice 0 only)
    |--------------------------------------------------------------------------
    |
    | A static bearer token that authenticates the operator panel as the
    | workspace member with the given email. An empty token disables the
    | guard entirely (fail closed). Replaced by Sanctum in slice 2.
    |
    */

    'panel_dev_token' => env('PANEL_DEV_TOKEN'),
    'panel_dev_member_email' => env('PANEL_DEV_MEMBER_EMAIL', 'owner@example.com'),

    'message_max_length' => 4000,

    /*
    |--------------------------------------------------------------------------
    | Visitor tokens
    |--------------------------------------------------------------------------
    |
    | A visitor token stops working after this many days without activity; the
    | widget then silently starts over as a new visitor. Activity is recorded at
    | most once per touch interval.
    |
    */

    'visitor_token_ttl_days' => 30,
    'visitor_touch_interval_minutes' => 5,

    /*
    |--------------------------------------------------------------------------
    | Rate limits (requests per minute)
    |--------------------------------------------------------------------------
    */

    'rate_limits' => [
        'widget_session_ip' => 10,
        'widget_session_site' => 120,
        'widget_messages' => 20,
        'widget_profile' => 10,
        'widget_read' => 60,
        'panel' => 120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Realtime settings handed to the widget
    |--------------------------------------------------------------------------
    |
    | These are public by design (the Reverb app key is not a secret) and are
    | returned to the widget so the embed snippet needs no WebSocket settings.
    |
    */

    'realtime' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('REVERB_HOST'),
        'port' => (int) env('REVERB_PORT', 443),
        'scheme' => env('REVERB_SCHEME', 'https'),
    ],

];

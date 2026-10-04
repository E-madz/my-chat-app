<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Operator (panel) authentication
    |--------------------------------------------------------------------------
    |
    | Operators log in with email and password and receive a Sanctum bearer
    | token that expires after this many days. The expiry is set on each token
    | at login (sanctum.expiration stays null).
    |
    */

    'panel_token_ttl_days' => 7,
    'password_min_length' => 10,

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
        // Login attempts per email+IP, and in total per IP.
        'auth_login_email_ip' => 5,
        'auth_login_ip' => 20,
        // Password changes (each attempt checks the current password).
        'auth_password' => 5,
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

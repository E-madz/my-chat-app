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

];

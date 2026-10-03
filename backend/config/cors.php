<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing
    |--------------------------------------------------------------------------
    |
    | The widget runs on arbitrary customer websites, so browsers must be allowed
    | to call the API from any origin. CORS is not the access control here: no
    | cookies are used (credentials are bearer tokens), and which origins may use
    | a site key is enforced server-side by the EnsureAllowedOrigin middleware.
    |
    | Retry-After is exposed so the widget can tell the visitor how long to wait.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 0,

    'supports_credentials' => false,

];

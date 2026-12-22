<?php

declare(strict_types=1);

return [

    'url' => env('POWERSYNC_URL'),

    // Minutes. PowerSync does not accept tokens older than 60 minutes.
    'token_lifetime' => (int) env('POWERSYNC_TOKEN_LIFETIME', 5),

    // PEM text, for servers without a persistent disk. When empty, the file made by powersync:keys is used.
    'private_key' => env('POWERSYNC_PRIVATE_KEY'),

    'routes' => [
        'prefix' => 'api/powersync',

        // Not applied to the jwks route: the PowerSync service calls it without a user.
        'middleware' => ['api', 'auth:sanctum'],
    ],

    // Table name used by the device => SyncTable class.
    'tables' => [],

];

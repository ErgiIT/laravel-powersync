<?php

declare(strict_types=1);

return [

    'url' => env('POWERSYNC_URL'),

    'routes' => [
        'prefix' => 'api/powersync',

        // The demo client is served by this app, so it is signed in with the session cookie.
        'middleware' => ['web', 'auth'],
    ],

    'tables' => [
        'lists' => App\PowerSync\ListsTable::class,
        'todos' => App\PowerSync\TodosTable::class,
    ],

];

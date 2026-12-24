<?php

return [

    /*
     * The HTTP API for rules, validators and validator rules.
     *
     * The API can read, change and delete the validation rules of the application, so it is off by default.
     */
    'routes' => [

        /* Set to true to register the routes. The middleware below is then required. */
        'enabled' => false,

        /* The URI prefix of every route. */
        'prefix' => 'api',

        /*
         * The middleware that protects every route, for example ['api', 'auth:sanctum', 'can:manage-validation'].
         *
         * The application does not start when the routes are enabled and this list has no known protection. Laravel's
         * "auth", "auth.basic" and "can" are known, also through an alias or a group. The package cannot check that the
         * middleware that you name denies the right users.
         */
        'middleware' => [],

        /*
         * Your own middleware classes that refuse a request without permission, for example
         * [App\Http\Middleware\EnsureAdmin::class]. The package counts them, and their subclasses, as protection.
         */
        'protecting_middleware' => [],
    ],
];

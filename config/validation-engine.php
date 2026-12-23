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
         * The application does not start when the routes are enabled and this list is empty, or contains only
         * middleware that does not check who sends the request, such as "api", "web" and "throttle". The package cannot check that the middleware that you name denies the right users.
         */
        'middleware' => [],
    ],
];

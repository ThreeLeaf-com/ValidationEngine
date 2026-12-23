<?php

namespace ThreeLeaf\ValidationEngine\Http;

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use LogicException;

/** Refuses to register the API routes without middleware that can protect them. */
class RouteProtection
{
    /** @var string[] The names of common middleware that does not check who sends the request. */
    private const UNPROTECTED = ['', 'api', 'web', 'throttle', SubstituteBindings::class];

    /**
     * Check that the route group that is open now has middleware that can protect the routes.
     *
     * The check finds missing protection. It cannot tell whether the middleware denies the right users.
     *
     * @param Router $router The router that is about to load the API routes.
     *
     * @return void
     * @throws LogicException When the group has only middleware that does not check who sends the request, or none.
     */
    public static function assertProtected(Router $router): void
    {
        $groups = $router->getGroupStack();

        foreach ((array)(end($groups)['middleware'] ?? []) as $middleware) {
            $name = is_string($middleware) ? trim(explode(':', $middleware, 2)[0]) : '';
            if (!in_array($name, self::UNPROTECTED, true)) {
                return;
            }
        }

        throw new LogicException(
            'The ValidationEngine API routes have no middleware that protects them, so they are not registered. '
            . 'They can change and delete validation rules. Set validation-engine.routes.middleware, for example to '
            . "['api', 'auth:sanctum', 'can:manage-validation'], or set validation-engine.routes.enabled to false. "
            . 'If your application includes routes/api.php itself, add the middleware to that route group.'
        );
    }
}

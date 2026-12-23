<?php

namespace ThreeLeaf\ValidationEngine\Http;

use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use LogicException;

/** Refuses to register the API routes without middleware that can protect them. */
class RouteProtection
{
    /**
     * @var string[] Laravel middleware that does not check who sends the request. <code>auth.session</code> is here,
     * because it lets a request without a user pass.
     */
    private const UNPROTECTED = [
        '',
        'api',
        'web',
        'auth.session',
        'guest',
        'throttle',
        'bindings',
        'cache.headers',
        'precognitive',
        AddQueuedCookiesToResponse::class,
        AuthenticateSession::class,
        EncryptCookies::class,
        HandleCors::class,
        HandlePrecognitiveRequests::class,
        PreventRequestForgery::class,
        RedirectIfAuthenticated::class,
        SetCacheHeaders::class,
        ShareErrorsFromSession::class,
        StartSession::class,
        SubstituteBindings::class,
        ThrottleRequests::class,
    ];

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
        $group = end($groups) ?: [];
        $middleware = array_filter((array)($group['middleware'] ?? []), is_string(...));
        $excluded = array_filter((array)($group['excluded_middleware'] ?? []), is_string(...));

        foreach (array_diff($middleware, $excluded) as $name) {
            if (self::canProtect(ltrim(trim(explode(':', $name, 2)[0]), '\\'))) {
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

    /**
     * Tell whether a middleware can check who sends the request.
     *
     * @param string $name The alias, group or class name, without parameters.
     *
     * @return bool False for the known middleware that does not, and for its subclasses.
     */
    private static function canProtect(string $name): bool
    {
        foreach (self::UNPROTECTED as $unprotected) {
            if (strcasecmp($name, $unprotected) === 0 || is_subclass_of($name, $unprotected)) {
                return false;
            }
        }

        return true;
    }
}

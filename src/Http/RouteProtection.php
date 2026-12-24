<?php

namespace ThreeLeaf\ValidationEngine\Http;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Container\Container;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses API routes without middleware that can protect them.
 *
 * The check runs twice. {@link self::assertProtected()} runs before the routes are registered, so that the application
 * does not start without protection. As middleware, this class repeats the check for each request, because Laravel does
 * not load the route file when the routes are cached, and an application can change a route or a middleware group later.
 *
 * Both checks use the list that the router runs, with aliases, groups and exclusions resolved.
 */
class RouteProtection
{
    /**
     * @var class-string[] Laravel middleware that refuses a request without a user or without permission.
     *
     * The list names what protects, not what does not. An application can put any class into a group such as
     * <code>api</code>, so a class that this package does not know must not count.
     */
    private const PROTECTING = [
        Authenticate::class,
        AuthenticateWithBasicAuth::class,
        Authorize::class,
    ];

    public function __construct(
        private readonly Router $router,
    )
    {
    }

    /**
     * Refuse the request when no middleware of its route can protect it.
     *
     * @param Request $request The request.
     * @param Closure $next    The next middleware.
     *
     * @return Response The response.
     * @throws LogicException When the route has no known protection.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if (!$route instanceof Route || !self::canProtect($this->router->gatherRouteMiddleware($route))) {
            throw self::unprotected();
        }

        return $next($request);
    }

    /**
     * Check that the route group that is open now has middleware that can protect the routes.
     *
     * The check finds missing protection. It cannot tell whether the middleware denies the right users.
     *
     * @param Router $router The router that is about to load the API routes.
     *
     * @return void
     * @throws LogicException When the group has no known protection.
     */
    public static function assertProtected(Router $router): void
    {
        self::loadKernelMiddleware($router);

        $groups = $router->getGroupStack();
        $group = end($groups) ?: [];
        $group['middleware'] = self::names($group['middleware'] ?? []);
        $group['excluded_middleware'] = self::names($group['excluded_middleware'] ?? []);

        /* A route with the settings of the group, which is not registered. It gives the same list as a real one. */
        $route = $router->newRoute(['GET'], '/', ['uses' => fn() => null]);
        $route->setAction($group + $route->getAction());

        if (!self::canProtect($router->gatherRouteMiddleware($route))) {
            throw self::unprotected();
        }
    }

    /**
     * Give the router the aliases and groups of the HTTP kernel.
     *
     * The kernel does this when Laravel creates it. For a request that is before the service providers run, but a
     * console command such as <code>route:cache</code> has no HTTP kernel yet. The kernel replaces the groups, so the
     * changes that service providers already made are applied again.
     *
     * @param Router $router The router.
     *
     * @return void
     */
    private static function loadKernelMiddleware(Router $router): void
    {
        $container = Container::getInstance();
        if ($container->resolved(Kernel::class)) {
            return;
        }

        $aliases = $router->getMiddleware();
        $groups = $router->getMiddlewareGroups();
        $container->make(Kernel::class);

        foreach ($aliases as $name => $class) {
            $router->aliasMiddleware($name, $class);
        }
        foreach ($groups as $group => $middleware) {
            foreach ($middleware as $name) {
                $router->pushMiddlewareToGroup($group, $name);
            }
        }
    }

    /**
     * Get the names in a middleware setting.
     *
     * A closure is left out: nothing tells what it does, so it is not known protection.
     *
     * @param mixed $middleware One name or a list.
     *
     * @return string[] The names, as they are written.
     */
    private static function names(mixed $middleware): array
    {
        return array_values(array_filter((array)$middleware, is_string(...)));
    }

    /**
     * Tell whether a list contains middleware that checks who sends the request.
     *
     * @param array<Closure|string> $middleware The resolved middleware: class names, with or without parameters.
     *
     * @return bool True for a class of {@link self::PROTECTING} that decides as Laravel does, and for a class of the
     *              configuration or its subclass.
     */
    private static function canProtect(array $middleware): bool
    {
        $configured = self::names(config('validation-engine.routes.protecting_middleware'));

        foreach (self::names($middleware) as $name) {
            $class = explode(':', $name, 2)[0];
            foreach ($configured as $own) {
                if (is_a($class, $own, true)) {
                    return true;
                }
            }
            foreach (self::PROTECTING as $known) {
                if (self::decidesLike($class, $known)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Tell whether a class is a middleware of Laravel, or a subclass that does not change what it decides.
     *
     * An application often extends <code>Authenticate</code> to choose the address of its sign-in page. A subclass that
     * overrides another method can let a guest pass, so the application must name it in the configuration.
     *
     * @param string       $class The class name to check.
     * @param class-string $known The middleware of Laravel.
     *
     * @return bool True if the class refuses the same requests.
     */
    private static function decidesLike(string $class, string $known): bool
    {
        if (!is_a($class, $known, true)) {
            return false;
        }

        foreach ((new ReflectionClass($known))->getMethods() as $method) {
            if ($method->name !== 'redirectTo' && (new ReflectionMethod($class, $method->name))->class !== $method->class) {
                return false;
            }
        }

        return true;
    }

    /** Make the exception for routes without protection. */
    private static function unprotected(): LogicException
    {
        return new LogicException(
            'The ValidationEngine API routes have no middleware that is known to protect them. '
            . 'They can change and delete validation rules. Set validation-engine.routes.middleware, for example to '
            . "['api', 'auth:sanctum', 'can:manage-validation'], or set validation-engine.routes.enabled to false. "
            . 'If your application includes routes/api.php itself, add the middleware to that route group. '
            . 'If your own middleware class protects the routes, add its class name to '
            . 'validation-engine.routes.protecting_middleware.'
        );
    }
}

<?php

namespace ThreeLeaf\ValidationEngine\Providers;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ThreeLeaf\ValidationEngine\Http\RouteProtection;

class ValidationServiceProvider extends ServiceProvider
{
    /** @var string The path of the package configuration. */
    private const CONFIG_PATH = __DIR__ . '/../../config/validation-engine.php';

    /** @var string The start of each route name. Without it, an own resource <code>rules</code> of the application stops <code>route:cache</code>. */
    private const ROUTE_NAME_PREFIX = 'validation-engine.';

    /** Merge the default configuration. */
    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_PATH, 'validation-engine');
    }

    /**
     * This method is responsible for bootstrapping the service provider.
     * It is called after all other service providers have been registered.
     *
     * @return void
     * @noinspection PhpUnused
     */
    public function boot(): void
    {
        /* Include the required database migration scripts */
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');

        $this->publishes([self::CONFIG_PATH => config_path('validation-engine.php')], 'validation-engine-config');


        $this->runRouteProtectionFirst();
        $this->registerRoutes();
    }

    /**
     * Give {@link RouteProtection} the highest priority of all route middleware.
     *
     * The <code>api</code> group of Laravel resolves <code>{rule}</code> from the database. Without a priority, a request to
     * an unprotected route would get <code>404</code> for an unknown ID before the check runs. The HTTP kernel sets the
     * list of the router when Laravel creates it, so the change must follow that.
     *
     * @return void
     */
    private function runRouteProtectionFirst(): void
    {
        $this->callAfterResolving(Kernel::class, function (): void {
            $router = $this->app->make(Router::class);
            if (!in_array(RouteProtection::class, $router->middlewarePriority, true)) {
                array_unshift($router->middlewarePriority, RouteProtection::class);
            }
        });
    }

    /**
     * Register the API routes when the host application turns them on.
     *
     * The route file refuses a group without protection. See {@link RouteProtection}.
     *
     * @return void
     */
    private function registerRoutes(): void
    {
        /* A value that is not clearly true, for example a misspelled word, leaves the routes off. */
        if (!filter_var(config('validation-engine.routes.enabled'), FILTER_VALIDATE_BOOL)) {
            return;
        }

        /* The defaults are repeated, because an application can replace the routes array and leave keys out. */
        Route::prefix(config('validation-engine.routes.prefix') ?? 'api')
            ->name(self::ROUTE_NAME_PREFIX)
            ->middleware(config('validation-engine.routes.middleware') ?? [])
            ->group(fn() => $this->loadRoutesFrom(__DIR__ . '/../../routes/api.php'));
    }
}

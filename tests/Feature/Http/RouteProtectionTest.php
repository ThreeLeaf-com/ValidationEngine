<?php

namespace Tests\Feature\Http;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\AllowEveryRequest;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Http\Controllers\Api\RuleController;
use ThreeLeaf\ValidationEngine\Http\Requests\RuleRequest;
use ThreeLeaf\ValidationEngine\Http\Requests\ValidatorRequest;
use ThreeLeaf\ValidationEngine\Http\Requests\ValidatorRuleRequest;
use ThreeLeaf\ValidationEngine\Http\RouteProtection;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;
use ThreeLeaf\ValidationEngine\Providers\ValidationServiceProvider;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;

/** Test {@link RouteProtection} and the registration of the API routes. */
class RouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTE_FILE = __DIR__ . '/../../../routes/api.php';

    private const PROTECTED = ['auth', 'can:manage-validation'];

    /** Test that a default install registers no routes of the package. */
    #[Test]
    public function defaultInstallRegistersNoRoutes()
    {
        $this->assertSame(
            ['enabled' => false, 'prefix' => 'api', 'middleware' => [], 'protecting_middleware' => []],
            config('validation-engine.routes'),
        );
        $this->assertSame([], $this->packageRoutes());
        $this->getJson('/api/rules')->assertNotFound();
        $this->postJson('/api/validators', ['name' => 'Open'])->assertNotFound();
        $this->assertDatabaseCount(Validator::TABLE_NAME, 0);
    }

    /** Test the values that leave the routes off. */
    #[Test]
    #[DataProvider('disabledValues')]
    public function routesStayOffUnlessEnabledIsTrue(mixed $enabled)
    {
        $this->bootPackage(['enabled' => $enabled, 'middleware' => self::PROTECTED]);

        $this->assertSame([], $this->packageRoutes());
    }

    /** @return array<string, array{mixed}> */
    public static function disabledValues(): array
    {
        return [
            'null' => [null],
            'false' => [false],
            'text false' => ['false'],
            'empty text' => [''],
            'misspelled word' => ['ture'],
        ];
    }

    /** Test the values that turn the routes on, for example from an env() call in the published file. */
    #[Test]
    #[DataProvider('enabledValues')]
    public function routesAreOnWhenEnabledIsTrue(mixed $enabled)
    {
        $this->bootPackage(['enabled' => $enabled, 'middleware' => self::PROTECTED]);

        $this->assertNotEmpty($this->packageRoutes());
    }

    /** @return array<string, array{mixed}> */
    public static function enabledValues(): array
    {
        return ['true' => [true], 'text true' => ['true'], 'text 1' => ['1'], 'number 1' => [1]];
    }

    /** Test that the application does not start with open routes. */
    #[Test]
    #[DataProvider('unprotectedMiddleware')]
    public function enabledRoutesWithoutProtectionAreRefused(array $routes)
    {
        try {
            $this->bootPackage(['enabled' => true] + $routes);
            $this->fail('The package should refuse to register the routes.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('validation-engine.routes.middleware', $exception->getMessage());
        }

        $this->assertSame([], $this->packageRoutes());
    }

    /** @return array<string, array{array}> */
    public static function unprotectedMiddleware(): array
    {
        return [
            'missing' => [[]],
            'null' => [['middleware' => null]],
            'empty list' => [['middleware' => []]],
            'empty text' => [['middleware' => '']],
            'blank text' => [['middleware' => [' ']]],
            'api group' => [['middleware' => 'api']],
            'web group' => [['middleware' => ['web']]],
            'rate limit' => [['middleware' => ['api', 'throttle:60,1']]],
            'rate limit class' => [['middleware' => ['api', ThrottleRequests::with(60, 1)]]],
            'rate limit subclass' => [['middleware' => [ThrottleRequestsWithRedis::class]]],
            'other letter case' => [['middleware' => ['API', strtolower(ThrottleRequests::class)]]],
            'guests only' => [['middleware' => ['api', 'guest']]],
            'guests only class' => [['middleware' => ['api', RedirectIfAuthenticated::class]]],
            'session user' => [['middleware' => ['web', 'auth.session']]],
            'session user class' => [['middleware' => ['web', AuthenticateSession::class]]],
            'bindings alias' => [['middleware' => ['bindings']]],
            'cache headers' => [['middleware' => ['api', 'cache.headers:public']]],
            'cache headers class' => [['middleware' => [SetCacheHeaders::class]]],
            'precognitive' => [['middleware' => ['api', 'precognitive']]],
            'precognitive class' => [['middleware' => [HandlePrecognitiveRequests::class]]],
            'queued cookies' => [['middleware' => [AddQueuedCookiesToResponse::class]]],
            'encrypted cookies' => [['middleware' => [EncryptCookies::class]]],
            'cross-origin headers' => [['middleware' => [HandleCors::class]]],
            'request forgery' => [['middleware' => [PreventRequestForgery::class]]],
            'session errors' => [['middleware' => [ShareErrorsFromSession::class]]],
            'session' => [['middleware' => [StartSession::class]]],
            'input class' => [['middleware' => [TrimStrings::class]]],
            'class that the package does not know' => [['middleware' => ['api', AllowEveryRequest::class]]],
            'name that nothing defines' => [['middleware' => ['api', 'auht']]],
            'bindings' => [['middleware' => [SubstituteBindings::class]]],
            'bindings with a leading backslash' => [['middleware' => ['\\' . SubstituteBindings::class]]],
        ];
    }

    /** Test that an application that includes the route file gets the same check. */
    #[Test]
    public function includedRouteFileWithoutProtectionIsRefused()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('validation-engine.routes.middleware');

        Route::middleware('api')->prefix('api')->group(self::ROUTE_FILE);
    }

    /** Test that a route file outside every group is refused. */
    #[Test]
    public function includedRouteFileWithoutGroupIsRefused()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('validation-engine.routes.middleware');

        require self::ROUTE_FILE;
    }

    /** Test that the include of version 2.x works with protection, while the setting is off. */
    #[Test]
    public function includedRouteFileWithProtectionWorks()
    {
        Route::middleware(['api', ...self::PROTECTED])->prefix('admin')->group(self::ROUTE_FILE);
        $this->defineAbility();

        $this->getJson('/admin/rules')->assertUnauthorized();
        $this->actingAs($this->user(1))->getJson('/admin/rules')->assertOk();
    }

    /**
     * Test that middleware which the group excludes again does not count, whatever names the two lists use.
     *
     * @param array  $middleware The middleware of the group.
     * @param string $excluded   The middleware that the group excludes.
     */
    #[Test]
    #[DataProvider('excludedMiddleware')]
    public function excludedMiddlewareDoesNotProtect(array $middleware, string $excluded)
    {
        Route::aliasMiddleware('own-auth', AuthenticateForTest::class);
        Route::middlewareGroup('admin', ['auth']);

        $this->assertRefused(fn() => Route::middleware($middleware)->withoutMiddleware($excluded)->prefix('api')->group(self::ROUTE_FILE));
    }

    /** @return array<string, array{array, string}> */
    public static function excludedMiddleware(): array
    {
        return [
            'alias and alias' => [['api', 'auth'], 'auth'],
            'alias and class' => [['api', 'auth'], Authenticate::class],
            'class and alias' => [['api', Authenticate::class], 'auth'],
            'alias with the same parameter' => [['api', 'auth:web'], 'auth:web'],
            'group and its member' => [['api', 'admin'], 'auth'],
            'group and group' => [['api', 'admin'], 'admin'],
            'subclass and parent' => [['api', AuthenticateForTest::class], Authenticate::class],
            'alias of a subclass and parent' => [['api', 'own-auth'], 'auth'],
        ];
    }

    /** Test that an exclusion which Laravel does not apply leaves the routes protected. */
    #[Test]
    public function exclusionWithOtherParametersKeepsTheProtection()
    {
        Route::middleware(['api', 'auth:web'])->withoutMiddleware('auth')->prefix('api')->group(self::ROUTE_FILE);

        $this->getJson('/api/rules')->assertUnauthorized();
    }

    /** Test that a class which the application adds to a group of Laravel does not count as protection. */
    #[Test]
    #[DataProvider('laravelGroups')]
    public function extendedLaravelGroupDoesNotProtect(string $group)
    {
        Route::pushMiddlewareToGroup($group, AllowEveryRequest::class);

        $this->assertRefused(fn() => Route::middleware($group)->prefix('api')->group(self::ROUTE_FILE));
    }

    /** @return array<string, array{string}> */
    public static function laravelGroups(): array
    {
        return ['api' => ['api'], 'web' => ['web']];
    }

    /** Test that an alias or a group of the application counts as the classes that it stands for. */
    #[Test]
    public function aliasAndGroupWithoutProtectionAreRefused()
    {
        Route::aliasMiddleware('limit', ThrottleRequests::class);
        Route::middlewareGroup('admin', ['web', 'limit:60,1']);

        $this->assertRefused(fn() => Route::middleware(['api', 'limit:60,1'])->prefix('api')->group(self::ROUTE_FILE));
        $this->assertRefused(fn() => Route::middleware(['api', 'admin'])->prefix('api')->group(self::ROUTE_FILE));
    }

    /** Test that a subclass which can let a guest pass counts only when the configuration names it. */
    #[Test]
    #[DataProvider('changedSubclasses')]
    public function subclassThatChangesTheDecisionMustBeNamed(string $class)
    {
        $this->assertRefused(fn() => $this->bootPackage(['enabled' => true, 'middleware' => ['api', $class]]));

        $this->bootPackage(['enabled' => true, 'middleware' => ['api', $class], 'protecting_middleware' => [$class]]);
        $this->assertNotEmpty($this->packageRoutes());
    }

    /** @return array<string, array{class-string}> */
    public static function changedSubclasses(): array
    {
        return [
            'handle' => [HandleForTest::class],
            'authenticate' => [LenientAuthenticate::class],
            'unauthenticated' => [OptionalAuthenticate::class],
            'handle of the ability check' => [LenientAuthorize::class],
        ];
    }

    /** Test that the ability of a route group counts, which Laravel stores apart from the middleware. */
    #[Test]
    public function abilityOfTheGroupProtects()
    {
        Route::can('manage-validation')->prefix('api')->group(self::ROUTE_FILE);

        $this->getJson('/api/rules')->assertForbidden();
    }

    /** Test that a closure does not count, because nothing tells what it does. */
    #[Test]
    public function closureDoesNotProtect()
    {
        $this->assertRefused(fn() => Route::group(
            ['middleware' => ['api', fn($request, $next) => $next($request)]],
            self::ROUTE_FILE,
        ));
    }

    /**
     * Test the spellings of protection that the package accepts.
     *
     * @param array $middleware The middleware of the group.
     */
    #[Test]
    #[DataProvider('protectingMiddleware')]
    public function protectionIsFoundInEverySpelling(array $middleware)
    {
        Route::aliasMiddleware('own-auth', AuthenticateForTest::class);
        Route::middlewareGroup('admin', ['api', 'auth']);
        Route::middlewareGroup('staff', ['admin']);

        $this->bootPackage(['enabled' => true, 'middleware' => $middleware]);

        $this->assertNotEmpty($this->packageRoutes());
        $this->assertContains($this->getJson('/api/rules')->status(), [401, 403]);
    }

    /** @return array<string, array{array}> */
    public static function protectingMiddleware(): array
    {
        return [
            'alias' => [['api', 'auth']],
            'alias with a parameter' => [['api', 'auth:web']],
            'class' => [['api', Authenticate::class]],
            'class with a parameter' => [['api', Authenticate::using('web')]],
            'class with a leading backslash' => [['api', '\\' . Authenticate::class]],
            'subclass' => [['api', AuthenticateForTest::class]],
            'alias of a subclass' => [['api', 'own-auth']],
            'basic authentication' => [['api', 'auth.basic']],
            'ability only' => [['api', 'can:manage-validation']],
            'group' => [['admin']],
            'group in a group' => [['staff']],
        ];
    }

    /** Test that the check looks into the <code>api</code> group of the application. */
    #[Test]
    public function protectionInsideTheApiGroupCounts()
    {
        Route::pushMiddlewareToGroup('api', 'auth');

        Route::middleware('api')->prefix('api')->group(self::ROUTE_FILE);

        $this->getJson('/api/rules')->assertUnauthorized();
    }

    /** Test that the application can name its own middleware class, and that a subclass counts too. */
    #[Test]
    public function configuredMiddlewareProtects()
    {
        $this->bootPackage([
            'enabled' => true,
            'middleware' => ['api', RefuseEveryRequest::class],
            'protecting_middleware' => [AllowEveryRequest::class],
        ]);

        $this->getJson('/api/rules')->assertForbidden();
    }

    /** Test that empty names in the setting do not make other middleware count. */
    #[Test]
    #[DataProvider('emptyProtectingMiddleware')]
    public function emptyConfiguredMiddlewareProtectsNothing(mixed $names)
    {
        $this->assertRefused(fn() => $this->bootPackage([
            'enabled' => true,
            'middleware' => ['api', AllowEveryRequest::class, ''],
            'protecting_middleware' => $names,
        ]));
    }

    /** @return array<string, array{mixed}> */
    public static function emptyProtectingMiddleware(): array
    {
        return ['null' => [null], 'empty text' => [''], 'list of empty text' => [['']], 'other type' => [[true, null]]];
    }

    /** Test that a request is refused when a route loses its protection after the registration. */
    #[Test]
    public function routeThatLosesItsProtectionIsRefused()
    {
        Route::middlewareGroup('admin', ['auth']);
        $this->bootPackage(['enabled' => true, 'middleware' => ['admin']]);
        $this->getJson('/api/rules')->assertUnauthorized();

        Route::middlewareGroup('admin', []);

        $this->withoutExceptionHandling();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('validation-engine.routes.middleware');
        $this->getJson('/api/rules');
    }

    /** Test that the check also runs for routes that come from a route cache. */
    #[Test]
    public function cachedRouteWithoutProtectionIsRefused()
    {
        $this->bootPackage(['enabled' => true, 'middleware' => ['api', ...self::PROTECTED]]);
        $this->assertNotEmpty($this->packageRoutes());
        foreach (Route::getRoutes() as $route) {
            $route->withoutMiddleware(self::PROTECTED);
        }

        /* The compile step of route:cache, and the load step of the next request. */
        Route::setCompiledRoutes(Route::getRoutes()->compile());

        $this->assertInstanceOf(LogicException::class, $this->getJson('/api/rules')->assertStatus(500)->exception);
        $this->assertInstanceOf(LogicException::class, $this->postJson('/api/validators', ['name' => 'Open'])->assertStatus(500)->exception);
        $this->assertDatabaseCount(Validator::TABLE_NAME, 0);

        /* The api group resolves the ID, so without a priority this is 404. */
        $this->assertInstanceOf(LogicException::class, $this->getJson('/api/rules/' . Str::uuid())->assertStatus(500)->exception);
    }

    /** Test that a console command, which has no HTTP kernel, knows the aliases and groups of the application. */
    #[Test]
    #[DataProvider('laravelGroups')]
    public function checkKnowsTheKernelMiddlewareInAConsoleCommand(string $group)
    {
        $this->assertFalse($this->app->resolved(Kernel::class));
        $this->app->make('router')->flushMiddlewareGroups();
        $this->assertSame([], $this->app->make('router')->getMiddlewareGroups());
        Route::pushMiddlewareToGroup($group, 'own-auth');
        Route::aliasMiddleware('own-auth', AuthenticateForTest::class);
        Route::aliasMiddleware('throttle', AllowEveryRequest::class);

        $this->bootPackage(['enabled' => true, 'middleware' => $group]);

        $this->assertNotEmpty($this->packageRoutes());
        $this->assertSame(Authorize::class, Route::getMiddleware()['can'], 'An alias of the kernel.');
        $this->assertSame(AllowEveryRequest::class, Route::getMiddleware()['throttle'], 'An alias that a provider replaced.');
        $this->assertGreaterThan(1, count(Route::getMiddlewareGroups()[$group]));
    }

    /** Test that the route names leave the names of an own <code>rules</code> resource free, as route:cache needs. */
    #[Test]
    public function routeNamesDoNotClashWithTheApplication()
    {
        Route::apiResource('shop/rules', RuleController::class);
        Route::apiResource('shop/validators', RuleController::class);
        $this->bootPackage(['enabled' => true, 'middleware' => self::PROTECTED]);

        $this->assertTrue(Route::has('validation-engine.rules.index'));
        $this->assertSame('shop/rules', Route::getRoutes()->getByName('rules.index')->uri());
        $this->assertNotEmpty(Route::getRoutes()->compile()['attributes']);
        Route::getRoutes()->toSymfonyRouteCollection();
    }

    /** Test that a group entry without a name does not count. */
    #[Test]
    public function middlewareWithoutNameDoesNotProtect()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('validation-engine.routes.middleware');

        Route::group(['middleware' => [null]], self::ROUTE_FILE);
    }

    /** Test that protection from the inner route group counts. */
    #[Test]
    public function innerGroupProtects()
    {
        Route::middleware('api')->group(fn() => Route::middleware('auth')->prefix('api')->group(self::ROUTE_FILE));

        $this->getJson('/api/rules')->assertUnauthorized();
    }

    /** Test that the package adds no routes to a route cache. */
    #[Test]
    public function cachedRoutesAreNotRegisteredAgain()
    {
        $this->app->instance('routes.cached', true);

        $this->bootPackage(['enabled' => true, 'middleware' => self::PROTECTED]);

        $this->assertSame([], $this->packageRoutes());
    }

    /** Test that protection from an outer route group counts. */
    #[Test]
    public function outerGroupProtects()
    {
        Route::middleware('auth')->group(fn() => Route::middleware('api')->prefix('api')->group(self::ROUTE_FILE));

        $this->getJson('/api/rules')->assertUnauthorized();
    }

    /** Test that every endpoint refuses a guest with 401, and changes nothing. */
    #[Test]
    #[DataProvider('operations')]
    public function guestIsRefused(string $method, string $uri, array $data)
    {
        $this->enableProtectedRoutes();
        [$uri, $data] = $this->fill($uri, $data);
        $before = $this->rows();

        $this->json($method, $uri, $data)->assertUnauthorized();
        $this->assertSame($before, $this->rows());
    }

    /** Test that every endpoint refuses a user without the ability with 403, and changes nothing. */
    #[Test]
    #[DataProvider('operations')]
    public function userWithoutPermissionIsRefused(string $method, string $uri, array $data)
    {
        $this->enableProtectedRoutes();
        [$uri, $data] = $this->fill($uri, $data);
        $before = $this->rows();

        $this->actingAs($this->user(2))->json($method, $uri, $data)->assertForbidden();
        $this->assertSame($before, $this->rows());
    }

    /**
     * Test that every endpoint accepts a user with the ability.
     *
     * The middleware does not contain the <code>api</code> group, so this also tests the route bindings.
     */
    #[Test]
    #[DataProvider('operations')]
    public function userWithPermissionIsAllowed(string $method, string $uri, array $data, int $status)
    {
        $this->enableProtectedRoutes();
        [$uri, $data] = $this->fill($uri, $data);
        $before = $this->rows();

        $this->actingAs($this->user(1))->json($method, $uri, $data)->assertStatus($status);
        if (in_array($method, ['PUT', 'DELETE'], true) || $status === HttpCodes::HTTP_CREATED) {
            $this->assertNotSame($before, $this->rows(), 'The request should change a row.');
        }
    }

    /** @return array<string, array{string, string, array, int}> */
    public static function operations(): array
    {
        $rule = ['attribute' => 'changed', 'rule_type' => DayTimeRule::class];
        $link = ['validator_id' => '{validator}', 'order_number' => 7, 'active_status' => 'Active'];

        return [
            'list rules' => ['GET', '/api/rules', [], 200],
            'create rule' => ['POST', '/api/rules', $rule, 201],
            'show rule' => ['GET', '/api/rules/{rule}', [], 200],
            'update rule' => ['PUT', '/api/rules/{rule}', $rule, 200],
            'delete rule' => ['DELETE', '/api/rules/{rule}', [], 204],
            'list validators' => ['GET', '/api/validators', [], 200],
            'create validator' => ['POST', '/api/validators', ['name' => 'new'], 201],
            'show validator' => ['GET', '/api/validators/{validator}', [], 200],
            'update validator' => ['PUT', '/api/validators/{validator}', ['name' => 'changed'], 200],
            'delete validator' => ['DELETE', '/api/validators/{validator}', [], 204],
            'validate' => ['POST', '/api/validators/validate', ['validator_id' => 'unknown'], 422],
            'list links' => ['GET', '/api/validator-rules', [], 200],
            'create link' => ['POST', '/api/validator-rules', $link + ['rule_id' => '{free}'], 201],
            'show link' => ['GET', '/api/validator-rules/{validator}/{rule}', [], 200],
            'update link' => ['PUT', '/api/validator-rules/{validator}/{rule}', $link + ['rule_id' => '{rule}'], 200],
            'delete link' => ['DELETE', '/api/validator-rules/{validator}/{rule}', [], 204],
        ];
    }

    /** Test that the list of operations in this test is complete. */
    #[Test]
    public function operationsCoverEveryRoute()
    {
        $this->enableProtectedRoutes();

        /* The apiResource update routes answer PUT and PATCH, so they are one route and one operation here. */
        $this->assertCount(count(self::operations()), $this->packageRoutes());
    }

    /** Test that the prefix can be changed. */
    #[Test]
    public function prefixIsConfigurable()
    {
        $this->bootPackage(['enabled' => true, 'prefix' => 'internal/validation', 'middleware' => self::PROTECTED]);

        $this->getJson('/internal/validation/rules')->assertUnauthorized();
        $this->getJson('/api/rules')->assertNotFound();
    }

    /** Test that the form requests do not contain a check that always passes. */
    #[Test]
    public function formRequestsLeaveAuthorizationToTheRoutes()
    {
        foreach ([RuleRequest::class, ValidatorRequest::class, ValidatorRuleRequest::class] as $class) {
            $this->assertFalse(method_exists($class, 'authorize'), "$class should not look like it authorizes requests.");
        }
    }

    /** Test that the application can publish the configuration. */
    #[Test]
    public function configurationCanBePublished()
    {
        $paths = ValidationServiceProvider::pathsToPublish(ValidationServiceProvider::class, 'validation-engine-config');

        $this->assertSame([config_path('validation-engine.php')], array_values($paths));
        $this->assertFileExists(array_key_first($paths));
        $this->assertFalse((require array_key_first($paths))['routes']['enabled']);
    }

    /**
     * Check that the package refuses to register its routes.
     *
     * @param Closure $register Registers the routes.
     */
    private function assertRefused(Closure $register): void
    {
        try {
            $register();
            $this->fail('The package should refuse to register the routes.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('validation-engine.routes.middleware', $exception->getMessage());
            $this->assertSame([], $this->packageRoutes());
        }
    }

    /** Leave the package configuration at its defaults. */
    protected function setUpRoutes($app): void
    {
    }

    /** Turn on the routes for users with the ability <code>manage-validation</code>. */
    private function enableProtectedRoutes(): void
    {
        $this->bootPackage(['enabled' => true, 'middleware' => self::PROTECTED]);
        $this->defineAbility();
    }

    /**
     * Start the service provider again with other route settings.
     *
     * @param array $routes The value of <code>validation-engine.routes</code>.
     */
    private function bootPackage(array $routes): void
    {
        $this->app->make(Repository::class)->set('validation-engine.routes', $routes);
        (new ValidationServiceProvider($this->app))->boot();
        Route::getRoutes()->refreshNameLookups();
    }

    /** Give the ability <code>manage-validation</code> to user 1 only. */
    private function defineAbility(): void
    {
        Gate::define('manage-validation', fn(User $user) => $user->getAuthIdentifier() === 1);
    }

    /** Make a user that is not stored. */
    private function user(int $id): User
    {
        return (new User())->forceFill(['id' => $id]);
    }

    /**
     * Create rows, and put their IDs into a request.
     *
     * @return array{string, array} The URI and the data.
     */
    private function fill(string $uri, array $data): array
    {
        $validator = Validator::create(['name' => 'stored']);
        $rule = Rule::create(['attribute' => 'day', 'rule_type' => DayTimeRule::class]);
        $free = Rule::create(['attribute' => 'day', 'rule_type' => DayTimeRule::class]);
        ValidatorRule::create(['validator_id' => $validator->validator_id, 'rule_id' => $rule->rule_id]);

        $ids = ['{validator}' => $validator->validator_id, '{rule}' => $rule->rule_id, '{free}' => $free->rule_id];

        return [strtr($uri, $ids), array_map(fn($value) => is_string($value) ? strtr($value, $ids) : $value, $data)];
    }

    /**
     * Get every stored row.
     *
     * @return string The rows as JSON text, which two calls can compare.
     */
    private function rows(): string
    {
        return json_encode([Rule::all(), Validator::all(), ValidatorRule::all()]);
    }

    /**
     * Get the registered routes that use a controller of this package.
     *
     * @return string[] The route URIs.
     */
    private function packageRoutes(): array
    {
        $uris = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string)$route->getControllerClass(), 'ThreeLeaf\\ValidationEngine\\')) {
                $uris[] = $route->uri();
            }
        }

        return $uris;
    }
}

/** The authentication middleware of an application. */
class AuthenticateForTest extends Authenticate
{
    /** {@inheritDoc} */
    protected function redirectTo(Request $request): string
    {
        return '/sign-in';
    }
}

/** Middleware of an application that also accepts a guest. */
class OptionalAuthenticate extends Authenticate
{
    /** {@inheritDoc} */
    protected function unauthenticated($request, array $guards): void
    {
    }
}

/** Middleware of an application that lets every request pass before Laravel decides. */
class HandleForTest extends Authenticate
{
    /** {@inheritDoc} */
    public function handle($request, Closure $next, ...$guards): mixed
    {
        return $next($request);
    }
}

/** Middleware of an application that does not look for a user. */
class LenientAuthenticate extends Authenticate
{
    /** {@inheritDoc} */
    protected function authenticate($request, array $guards): void
    {
    }
}

/** Middleware of an application that ignores the ability. */
class LenientAuthorize extends Authorize
{
    /** {@inheritDoc} */
    public function handle($request, Closure $next, $ability, ...$models): mixed
    {
        return $next($request);
    }
}

/** The permission check of an application, which extends another class of the application. */
class RefuseEveryRequest extends AllowEveryRequest
{
    /** {@inheritDoc} */
    public function handle(Request $request, Closure $next): Response
    {
        abort(HttpCodes::HTTP_FORBIDDEN);
    }
}

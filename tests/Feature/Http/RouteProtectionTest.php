<?php

namespace Tests\Feature\Http;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClassConstant;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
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
        $this->assertSame(['enabled' => false, 'prefix' => 'api', 'middleware' => []], config('validation-engine.routes'));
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

    /** Test that no middleware of the list counts as protection. */
    #[Test]
    public function listedMiddlewareDoesNotProtect()
    {
        $listed = (new ReflectionClassConstant(RouteProtection::class, 'UNPROTECTED'))->getValue();
        $this->assertContains('auth.session', $listed);
        $this->assertContains(AuthenticateSession::class, $listed);

        foreach ($listed as $name) {
            try {
                Route::middleware(['api', $name])->prefix('api')->group(self::ROUTE_FILE);
                $this->fail("'$name' should not count as protection.");
            } catch (LogicException) {
                $this->assertSame([], $this->packageRoutes());
            }
        }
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
            'session' => [['middleware' => [StartSession::class]]],
            'bindings' => [['middleware' => [SubstituteBindings::class]]],
            'bindings with a leading backslash' => [['middleware' => ['\\' . SubstituteBindings::class]]],
        ];
    }

    /** Test that an application that includes the route file gets the same check. */
    #[Test]
    public function includedRouteFileWithoutProtectionIsRefused()
    {
        $this->expectException(LogicException::class);

        Route::middleware('api')->prefix('api')->group(self::ROUTE_FILE);
    }

    /** Test that a route file outside every group is refused. */
    #[Test]
    public function includedRouteFileWithoutGroupIsRefused()
    {
        $this->expectException(LogicException::class);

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

    /** Test that middleware which the group excludes again does not count. */
    #[Test]
    public function excludedMiddlewareDoesNotProtect()
    {
        $this->expectException(LogicException::class);

        Route::middleware(['api', 'auth'])->withoutMiddleware('auth')->prefix('api')->group(self::ROUTE_FILE);
    }

    /** Test that a group entry without a name does not count. */
    #[Test]
    public function middlewareWithoutNameDoesNotProtect()
    {
        $this->expectException(LogicException::class);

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

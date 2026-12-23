<?php

namespace Tests\Feature\OpenApi;

use Illuminate\Support\Facades\Route;
use OpenApi\Annotations\OpenApi;
use OpenApi\Attributes\Tag;
use OpenApi\Generator;
use OpenApi\Utils\SourceFinder;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Feature\TestCase;

/** Test that the OpenAPI attributes in src/ describe the routes in routes/api.php. */
class OpenApiRoutesTest extends TestCase
{
    /** Test that the document and the route file contain the same operations. */
    #[Test]
    public function documentContainsEveryRegisteredRoute()
    {
        $registered = $this->registeredOperations();

        $this->assertNotEmpty($registered, 'The route file should register routes.');
        $this->assertSame($registered, $this->documentedOperations());
    }

    /** Test that every operation uses a tag that a controller declares. */
    #[Test]
    public function operationsUseDeclaredTags()
    {
        $declaredTags = $this->declaredTags();
        $this->assertNotEmpty($declaredTags, 'The controllers should declare tags.');

        foreach ($this->document()->paths as $path) {
            foreach ($path->operations() as $operation) {
                $this->assertIsArray($operation->tags, "{$path->path} should have a tag.");
                $this->assertNotEmpty($operation->tags, "{$path->path} should have a tag.");
                foreach ($operation->tags as $tag) {
                    $this->assertContains($tag, $declaredTags, "{$path->path} uses a tag that no controller declares.");
                }
            }
        }
    }

    /** Test that every operation documents exactly the parameters that its path names, in the same order. */
    #[Test]
    public function operationsDocumentTheirPathParameters()
    {
        foreach ($this->document()->paths as $path) {
            preg_match_all('/\{([^}]+)}/', $path->path, $matches);
            foreach ($path->operations() as $operation) {
                $parameters = is_array($operation->parameters) ? $operation->parameters : [];
                $pathParameters = array_filter($parameters, fn($parameter) => $parameter->in === 'path');
                $this->assertSame($matches[1], array_column($pathParameters, 'name'), "{$operation->method} {$path->path}");
            }
        }
    }

    /** Test that a path with two parameters names them in the order that the route uses. */
    #[Test]
    public function validatorRulePathNamesMatchTheRoute()
    {
        $documented = array_column($this->document()->paths, 'path');
        $registered = array_map(fn($route) => '/' . $route->uri(), Route::getRoutes()->getRoutes());

        $this->assertContains('/api/validator-rules/{validator_id}/{rule_id}', $documented);
        $this->assertContains('/api/validator-rules/{validator_id}/{rule_id}', $registered);
        $this->assertNotContains('/api/validator-rules/{rule_id}/{validator_id}', $documented);
    }

    /**
     * Get the tags that the controllers of the registered routes declare.
     *
     * The document cannot supply them, because swagger-php adds a tag for every undeclared name that an operation uses.
     *
     * @return string[] The tag names.
     */
    private function declaredTags(): array
    {
        $tags = [];
        foreach (Route::getRoutes() as $route) {
            $controller = $route->getControllerClass();
            if ($controller === null) {
                continue;
            }
            foreach ((new ReflectionClass($controller))->getAttributes(Tag::class) as $attribute) {
                $tags[] = $attribute->newInstance()->name;
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * Get the operations that routes/api.php registers.
     *
     * HEAD is left out, because Laravel adds it to every GET route.
     *
     * @return string[] Sorted operations, for example <code>GET /api/rules/{}</code>.
     */
    private function registeredOperations(): array
    {
        $operations = [];
        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $operations[] = $this->describe($method, $route->uri());
            }
        }
        sort($operations);

        return $operations;
    }

    /**
     * Get the operations in the OpenAPI document.
     *
     * @return string[] Sorted operations, for example <code>GET /api/rules/{}</code>.
     */
    private function documentedOperations(): array
    {
        $operations = [];
        foreach ($this->document()->paths as $path) {
            foreach ($path->operations() as $operation) {
                $operations[] = $this->describe($operation->method, $path->path);
            }
        }
        sort($operations);

        return $operations;
    }

    /**
     * Describe an operation without its parameter names.
     *
     * The route file and the document name the same parameter differently: <code>{rule}</code> and
     * <code>{rule_id}</code>.
     *
     * @param string $method The HTTP method.
     * @param string $path   The route URI or document path.
     *
     * @return string The operation.
     */
    private function describe(string $method, string $path): string
    {
        return strtoupper($method) . ' /' . trim(preg_replace('/\{[^}]+}/', '{}', $path), '/');
    }

    /**
     * Generate the OpenAPI document from src/.
     *
     * Validation is off because the Info block is in util/generate-open-api.php, not in src/.
     *
     * @return OpenApi The document.
     */
    private function document(): OpenApi
    {
        $document = (new Generator())->generate(new SourceFinder([__DIR__ . '/../../../src']), validate: false);
        $this->assertFalse(Generator::isDefault($document->paths), 'The OpenAPI document should have paths.');

        return $document;
    }
}

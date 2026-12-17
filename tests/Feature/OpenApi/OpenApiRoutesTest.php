<?php

namespace Tests\Feature\OpenApi;

use Illuminate\Support\Facades\Route;
use OpenApi\Annotations\OpenApi;
use OpenApi\Generator;
use OpenApi\Utils\SourceFinder;
use PHPUnit\Framework\Attributes\Test;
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
        foreach ($this->document()->paths as $path) {
            foreach ($path->operations() as $operation) {
                $this->assertIsArray($operation->tags, "{$path->path} should have a tag.");
                foreach ($operation->tags as $tag) {
                    $this->assertStringStartsWith('ValidationEngine/', $tag, "{$path->path} uses a tag that no controller declares.");
                }
            }
        }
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
        $document = $this->document();
        $this->assertFalse(Generator::isDefault($document->paths), 'The OpenAPI document should have paths.');

        $operations = [];
        foreach ($document->paths as $path) {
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
        return (new Generator())->generate(new SourceFinder([__DIR__ . '/../../../src']), validate: false);
    }
}

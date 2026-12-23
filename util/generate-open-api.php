<?php
/** @noinspection PhpUnused */

require_once __DIR__ . '/../vendor/autoload.php';

use OpenApi\Attributes\Info;
use OpenApi\Generator;
use OpenApi\Utils\SourceFinder;

// Composer sets COMPOSER_DEV_MODE=0 for `composer install --no-dev`, which does not install swagger-php.
if (getenv('COMPOSER_DEV_MODE') === '0') {
    echo "\nDevelopment dependencies are not installed (composer install --no-dev); skipping OpenAPI generation.\n\n";
    exit(0);
}

$paths = [
    __FILE__,
    __DIR__ . '/../src',
];

#[Info(title: 'Generated API', version: '1.0')]
class OpenApiSpec
{
}

try {
    $targetDirectory = __DIR__ . '/../target';
    if (!is_dir($targetDirectory)) {
        mkdir($targetDirectory, 0755, true);
    }
    $targetFile = $targetDirectory . '/api-docs.json';

    // Remove the previous document first, so that a failed run does not leave one that looks current.
    if (is_file($targetFile) && !unlink($targetFile)) {
        throw new RuntimeException('Cannot remove the previous document ' . $targetFile);
    }

    // swagger-php reports a skipped class or an unresolved reference with trigger_error() and then continues.
    $problems = [];
    set_error_handler(function (int $level, string $message) use (&$problems): bool {
        $problems[] = $message;

        return true;
    }, E_USER_WARNING | E_USER_NOTICE);
    try {
        $openApi = (new Generator())->generate(new SourceFinder($paths));
    } finally {
        restore_error_handler();
    }

    $details = $problems === [] ? '' : "\nswagger-php reported problems:\n* " . implode("\n* ", $problems);

    // swagger-php sets an absent member to a placeholder string, not to null. Generator::isDefault() detects it.
    $pathCount = Generator::isDefault($openApi->paths) ? 0 : count($openApi->paths);
    if ($pathCount === 0 || Generator::isDefault($openApi->info)) {
        throw new RuntimeException(
            "The document is incomplete ($pathCount paths). Check that swagger-php can read the #[OA\\...] attributes in src/ and in this script.$details"
        );
    }

    if ($problems !== []) {
        throw new RuntimeException('The document has errors.' . $details);
    }

    if (file_put_contents($targetFile, $openApi->toJson()) === false) {
        throw new RuntimeException('Cannot write ' . $targetFile);
    }

    echo "\nSwagger documentation generated successfully.\n\n";
    echo "Scanned paths: \n* " . implode("\n* ", $paths) . "\n\n";
    echo 'Number of paths found: ' . $pathCount . "\n\n";
} catch (Throwable $e) {
    echo "\nError generating Swagger documentation: " . $e->getMessage() . "\n\n";
    exit(1);
}

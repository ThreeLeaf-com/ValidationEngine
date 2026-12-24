---
type: Testing Strategy
title: Testing Strategy
description: PHPUnit with Orchestra Testbench, two suites, an in-memory SQLite database with foreign keys enabled, and clover plus HTML coverage into target/.
resource: phpunit.xml
tags: [testing, phpunit, testbench, sqlite, coverage]
timestamp: 2026-12-23T00:00:00Z
---

# Schema

## Frameworks

- PHPUnit `^11.0`
- Orchestra Testbench `^11.0` (Laravel 13, which `composer.json` requires) — boots a Laravel application around the package

Testbench is what makes a package testable without a host application. Note that
the project `agents/.agent-config.json` metadata names Pest and Laravel Dusk;
neither is in `composer.json` and no test uses them. PHPUnit is the framework in
use.

## Suites

`phpunit.xml` declares two suites:

| Suite     | Directory       | Character                                                             |
| --------- | --------------- | --------------------------------------------------------------------- |
| `Unit`    | `tests/Unit`    | Rule classes, the cast, and the OpenAPI generator script, no database |
| `Feature` | `tests/Feature` | Models, services, controllers, and OpenAPI coverage, with database    |

Feature tests extend `Tests\Feature\TestCase`, which extends
`Orchestra\Testbench\TestCase`.

## Test environment

`TestCase::getEnvironmentSetUp()` sets the default connection to `testing` and
defines it as SQLite `:memory:`. It also turns on the API routes, which are off by
default, with the test middleware `AllowEveryRequest`.
`tests/Feature/Http/RouteProtectionTest.php` leaves that configuration out: it tests the
defaults, and every endpoint as a guest, without the ability and with it.

The environment variable `VALIDATION_ENGINE_TEST_DB` replaces SQLite with another
database. Its value is the URL of an **empty** database, because the tests drop all tables.
SQLite does not check column lengths or UUID columns, so run the suite on a server too
before a release:

```bash
docker run --rm -d --name ve-test-db -e MARIADB_ROOT_PASSWORD=test -e MARIADB_DATABASE=test \
  -p 127.0.0.1:33999:3306 mariadb:11.8
VALIDATION_ENGINE_TEST_DB='mariadb://root:test@127.0.0.1:33999/test' ./vendor/bin/phpunit
docker stop ve-test-db
```

For PostgreSQL, use a `pgsql://` URL.

When the driver is SQLite, `TestCase::setUp()` runs `PRAGMA foreign_keys=ON`. SQLite
ignores foreign keys by default, so the cascade behavior of
[`v_validator_rules`](/data/models/validator-rules-table.md) would go untested
without this line.

`getPackageProviders()` returns `ValidationServiceProvider`, which loads the
migrations.

## Factories

`database/factories` holds `RuleFactory`, `ValidatorFactory`, and
`ValidatorRuleFactory`. They are mapped through the
`Database\Factories\ThreeLeaf\ValidationEngine\Models\` PSR-4 namespace in
`composer.json`, which is what lets `HasFactory` resolve them for models in the
package namespace.

## Notable tests

`tests/Feature/Models/ReadmeTest.php` executes the usage example from
`README.md`. Changing that example without changing this test breaks the build —
which is the point.

`tests/Feature/OpenApi/OpenApiRoutesTest.php` compares the operations in the
generated OpenAPI document with the routes in `routes/api.php`. A new route
without an OpenAPI attribute fails this test.

`tests/Feature/OpenApi/OpenApiSchemaTest.php` compares real API responses with the
model schemas. A field that the schema does not describe fails this test.

## Coverage

`phpunit.xml` limits coverage source to `./src` and writes two reports:

- `target/coverage/clover.xml`
- `target/coverage/` (HTML)

`target/` is git-ignored. Refresh the README badge with
`php util/generate-coverage-badge.php` — see
[the DevOps guide](../../devops/README.md).

# Examples

```bash
./vendor/bin/phpunit

./vendor/bin/phpunit --testsuite Unit

./vendor/bin/phpunit --coverage-html target/coverage
```

There is no continuous integration workflow. The whole suite runs locally with
`./vendor/bin/phpunit` before a merge.

# Citations

- Verified 2026-09-04 against git HEAD — `phpunit.xml` suites, source include, and both coverage reports
- Verified 2026-12-23 against git HEAD — `tests/Feature/TestCase.php` turns on the routes and enables SQLite foreign keys
- Verified 2026-12-23 against git HEAD — `composer.json` requires phpunit ^11.0 and testbench ^11.0, and lists no Pest or Dusk dependency
- Verified 2026-11-07 against git HEAD — no `.github/workflows/` directory exists
- `tests/Feature/Models/ReadmeTest.php`
- `tests/Unit/Util/GenerateOpenApiScriptTest.php`
- `tests/Feature/OpenApi/OpenApiRoutesTest.php`
- `tests/Feature/OpenApi/OpenApiSchemaTest.php`

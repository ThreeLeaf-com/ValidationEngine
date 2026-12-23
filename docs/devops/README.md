# DevOps Guide

Internal operations for the ValidationEngine package. Audience: maintainers.

This package is a Composer library published to Packagist. It has no servers, no
environments, and no deployment in the usual sense. "Release" means tagging a
version and letting Packagist pick it up.

For internals, see the [Technical Manual](../knowledge/index.md). For consumer
instructions, see the [User Guide](../user-guide/README.md).

## Repository facts

| Item           | Value                                                      |
| -------------- | ---------------------------------------------------------- |
| Package        | `threeleaf/validation-engine`                              |
| Packagist      | https://packagist.org/packages/threeleaf/validation-engine |
| Default branch | `main`                                                     |
| License        | GPL-3.0+                                                   |
| CI             | None (the GitHub Actions workflow was removed)             |

There is no staging branch. Work branches are cut from `main` and merge back to
`main`.

## Continuous integration

The repository has no CI workflow. The GitHub Actions test workflow was
removed, and `agents/.agent-config.json` sets `versionControl.ciEnabled` to
`false`. Run the test suite locally before a merge (see Local setup).

`composer.json` sets `config.platform.php` to `8.3.38`, the lowest PHP release
that the package supports. Composer therefore locks development dependencies
that run on every supported PHP version, whatever PHP version runs Composer.

`require.php` has one floor for each PHP minor version
(`~8.3.38 || ~8.4.29 || ~8.5.14 || ^8.6.1`). A single `>=8.3.38` also accepts
releases such as 8.4.0 that do not have the
[PHP security fixes of 17 December 2026](https://www.php.net/archive/2026.php#2026-12-17-1).
When you raise a floor, raise the floor of each minor version, and set
`config.platform.php` to the lowest one.

## Local setup

```bash
composer update && composer install
```

`composer install` triggers the `post-install-cmd` hook, which runs
`php util/generate-open-api.php`. When the generator fails, it exits with
code 1, and the install fails too. swagger-php is a development dependency.
`composer install --no-dev` sets `COMPOSER_DEV_MODE=0`, and the generator then
skips with a message. In a development install, a missing swagger-php class
fails the install.

A `zircote/swagger-php` upgrade can fail the install. The generator uses
swagger-php classes directly, so a major version that removes a class it
imports makes the hook fail. swagger-php 7 removed
`OpenApi\SourceFinder`; the generator uses `OpenApi\Utils\SourceFinder`,
which exists in swagger-php 6.3.1 and later. `composer.json` therefore
requires `zircote/swagger-php` `^6.3.1 || ^7.0` and `darkaonline/l5-swagger`
`^11.0` in `require-dev`.
`tests/Unit/Util/GenerateOpenApiScriptTest.php` runs the generator, so the
test suite also shows this failure.

Run the tests:

```bash
./vendor/bin/phpunit
```

## Release procedure

1. Update the `version` field in `composer.json`, and give the version its own
   section in `CHANGELOG.md`.
2. Run `composer update && composer install` so `composer.lock` matches.
3. Confirm the test suite passes on each supported PHP version, and merge to `main`.
4. Create and push a tag for the merged commit. Tags have no `v` prefix. The first
   command stops the release when the tag does not agree with the `version` field:

    ```bash
    VERSION=3.0.0
    git fetch origin main &&
      git show origin/main:composer.json | grep -q "\"version\": \"$VERSION\"" &&
      git tag -a "$VERSION" -m "$VERSION" origin/main &&
      git push origin "$VERSION"
    ```

5. Packagist updates from the GitHub webhook. If it does not, sign in to
   Packagist and use the **Update** button on the package page. Then check that
   the [package page](https://packagist.org/packages/threeleaf/validation-engine)
   lists the version.

Packagist reads the tag, so the tag is the release. A `composer.json` version
bump with no tag publishes nothing. A tag that does not agree with the `version`
field also publishes nothing: Packagist ignores it. The tags 2.0.1 to 2.0.10 have
`2.0.0` in that field, and Packagist does not list them.

## Laravel requirement

`require` contains `laravel/framework` and not the smaller `illuminate/*`
packages. The form requests and the base controller use classes in
`Illuminate\Foundation`, and no maintained `illuminate/*` package contains them.

## Regenerate the OpenAPI specification

```bash
php util/generate-open-api.php
```

`util/generate-open-api.php` is the only generator in `util/`. Earlier revisions
of `README.md` named a `util/generate-swagger.php` that never existed; that
reference has been corrected.

The generator writes `target/api-docs.json` (git-ignored) and prints the number
of paths it found. It reads the `#[OA\...]` PHP attributes in `src/`.

It exits with code 1, and writes no document, when the result has no paths or no
`Info` block, or when swagger-php reports a problem such as an invalid attribute
or a reference to a missing schema. Such a document therefore fails
`composer install` and the test suite. `tests/Feature/OpenApi/OpenApiRoutesTest.php` also checks that the
document has an operation for every route in `routes/api.php`.

## Refresh the coverage badge

Run the suite with coverage, then regenerate the badge that `README.md` embeds:

```bash
./vendor/bin/phpunit --coverage-clover target/coverage/clover.xml
php util/generate-coverage-badge.php
```

The badge is written to `public/images/coverage-badge.svg`, which **is** tracked.
`target/` is git-ignored.

## Documentation

The documentation bundle is validated with:

```bash
python3 scripts/okf_validate.py docs/knowledge
```

Fix every error and every warning before merging a documentation change. See the
`okf-bundle` skill for the concept format.

## Agent configuration

`agents/.agent-config.json` is **git-ignored** in this repository, matching the
convention in `developer-toolkit`. It is a per-checkout file. A schema change to
it must be applied in each working copy; it does not travel in a pull request.
The same applies to `.cursorrules` and `work-items/`.

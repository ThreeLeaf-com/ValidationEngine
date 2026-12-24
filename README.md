# ThreeLeaf.com Validation Engine

**A Laravel library for managing dynamic validation rules and configurations.**

**Supports Laravel 13 on PHP 8.3.38+, 8.4.29+, 8.5.14+, or 8.6.1+**

Laravel 12 and PHP 8.2 are not supported. See the [upgrade notes](UPGRADE.md) for the steps from 2.x and the [changelog](CHANGELOG.md) for all changes.

## Overview

The `ValidationEngine` library provides a robust solution for managing validation rules and configurations in a dynamic manner. It allows you to define validators that group multiple rules and apply them based on various criteria, such as time and status.
This library is particularly useful for scenarios where validation logic needs to be customized or adjusted without directly modifying the codebase.

## Documentation

- [User Guide](docs/user-guide/README.md) — installation, concepts, rule types, and writing your own rule
- [Technical Manual](docs/knowledge/index.md) — architecture, data model, API reference, and security notes
- [DevOps Guide](docs/devops/README.md) — CI, release procedure, and maintainer tasks

# ValidationEngine

[![Latest Stable Version](https://poser.pugx.org/threeleaf/validation-engine/v/stable)](https://packagist.org/packages/threeleaf/validation-engine)
[![GitHub last commit](https://img.shields.io/github/last-commit/ThreeLeaf-com/ValidationEngine)](https://github.com/ThreeLeaf-com/ValidationEngine/commits/main)
![Coverage](./public/images/coverage-badge.svg)
[![PHP Version](https://img.shields.io/packagist/php-v/threeleaf/validation-engine)](https://packagist.org/packages/threeleaf/validation-engine)
[![License](https://poser.pugx.org/threeleaf/validation-engine/license)](https://packagist.org/packages/threeleaf/validation-engine)
[![Total Downloads](https://poser.pugx.org/threeleaf/validation-engine/downloads)](https://packagist.org/packages/threeleaf/validation-engine)

## Installation

Install the library via Composer:

```bash
composer require threeleaf/validation-engine
```

Run the migrations to create the necessary tables:

```bash
php artisan migrate
```

## Usage

### Setting Up and Use Validators

To create a new validator and associate rules with it, use the `Validator` and `Rule` models:

```php
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator as LaravelValidator;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;
use ThreeLeaf\ValidationEngine\Rules\EnumRule;

/* Create a new validator */
$newValidator = Validator::create([
    'name' => 'StateAndTimeValidator',
    'description' => 'Validates state and checks time for Monday business hours.',
    'active_status' => ActiveStatus::ACTIVE,
]);

/* Create a rule */
$newRule = Rule::create([
    'attribute' => 'active_status',
    'rule_type' => EnumRule::class,
    'parameters' => [
        'enumClass' => ActiveStatus::class,
        'allowedValues' => [ActiveStatus::ACTIVE],
    ],
]);

/* Associate the rule with the validator */
ValidatorRule::create([
    'validator_id' => $newValidator->validator_id,
    'rule_id' => $newRule->rule_id,
    'order_number' => 1,
    'active_status' => ActiveStatus::ACTIVE,
]);

/* Retrieve the validator */
$validator = Validator::where('name', 'StateAndTimeValidator')->first();

/* Extract the rule */
$rule = $validator->rules->first->get();

/* Build the rule object from the stored parameters */
$compiledRules = [
    $rule->attribute => [$rule->instantiateRule()],
];

/* Serialize the value you want to validate. */
$data = ['active_status' => ActiveStatus::ACTIVE->value];

/* Create the validator */
$validator = LaravelValidator::make($data, $compiledRules);

if ($validator->passes()) {
    Log::info('Success!');
}
```

### HTTP API

The package contains a CRUD API for rules and validators. It is **off** by default, because it can change and delete your validation rules. To use it, publish the configuration, turn the routes on and name the middleware that protects them:

```bash
php artisan vendor:publish --tag=validation-engine-config
```

```php
/* config/validation-engine.php */
'routes' => [
    'enabled' => true,
    'prefix' => 'api',
    'middleware' => ['api', 'auth:sanctum', 'can:manage-validation'],
],
```

The application does not start when the routes are on without protection. If your own middleware class protects them, name it in `protecting_middleware` too. See [Route Protection](docs/knowledge/security/route-protection.md).

## Contributing

Contributions are welcome! Please submit a pull request or open an issue to discuss your ideas.

## License

This library is open-sourced software licensed under the [GPL-3.0+](https://www.gnu.org/licenses/gpl-3.0.html).

## Miscellaneous

### OpenApi Documentation

OpenAPI documentation can be generated within the application using the command:

```bash
php util/generate-open-api.php
```

### Generate Coverage Badge

After running the tests with code coverage, run the following script to update the coverage badge:

```bash
php util/generate-coverage-badge.php
```

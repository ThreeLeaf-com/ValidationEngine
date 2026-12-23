---
type: Architecture
title: System Overview
description: Package structure of the ValidationEngine Laravel library, the rule/validator/join model, and the path a validation request takes through the service layer.
resource: src/Providers/ValidationServiceProvider.php
tags: [architecture, laravel, package, validation]
timestamp: 2026-12-23T18:00:00Z
---

# Schema

ValidationEngine is a Laravel **library package**, not an application. The host
application installs it with Composer and gets three database tables, an HTTP
API, and a set of validation rule classes.

## Package registration

`ValidationServiceProvider` is the single entry point. Composer's `extra.laravel.providers`
key auto-discovers it. The provider loads the migrations in `database/migrations`
and the defaults in `config/validation-engine.php`. It registers no container
bindings.

It registers `routes/api.php` only when the host application turns the routes on
and names the middleware that protects them. See
[Route Protection](/security/route-protection.md).

## The three-part model

| Concept       | Table               | Role                                              |
| ------------- | ------------------- | ------------------------------------------------- |
| Rule          | `v_rules`           | One check: an attribute, a rule class, parameters |
| Validator     | `v_validators`      | A named group of rules                            |
| ValidatorRule | `v_validator_rules` | Join row that adds order and active status        |

A `Validator` reaches its rules through a `belongsToMany` relation across the
join table. Full column detail is in [the data model](/data/models/index.md).

The design goal is that validation logic lives in **data**, not in code. An
operator adds or reorders a rule by writing a row, and no deployment is needed.

## Layers

```
routes/api.php
  -> Http/Controllers/Api/*Controller
       -> Http/Requests/*Request      (input validation)
       -> Services/ValidatorService   (runValidator, runValidatorById)
            -> Services/RuleService   (validateRules, compileRule)
                 -> Models/Rule::instantiateRule()
                      -> Rules/<Type>Rule::isValidFor()
```

`ValidatorService` holds a readonly `RuleService` injected through the
constructor. `RuleService` has no dependencies.

## The validation path

`ValidatorService::runValidatorById()` accepts either a `validator_id` or a
`name`. It matches on both columns and requires `active_status` to be `ACTIVE`.
If no validator matches, it returns `false` — a missing validator and a failed
validation give the same answer to the caller.

`RuleService::validateRules()` loops the rules in order. For each rule it calls
`Rule::instantiateRule()`, then `isValidFor($data[$rule->attribute] ?? null)`.
A missing attribute passes `null` to the rule rather than skipping the rule.
The loop stops at the first failure.

`ValidatorService::runValidator()` reads the rules through `$validator->rules()`. That
relation contains only the active join rows, in the order of `order_number` and then
`rule_id`. See [`v_validator_rules`](/data/models/validator-rules-table.md).

A validator without an active rule returns `false`. `runValidatorById()` gives the
same answer for an inactive validator. An
empty list of checks would otherwise accept all data, and to switch off the last rule
would open the validator. `RuleService::validateRules()` is the lower level: it accepts
all data for an empty array.

# Examples

Run a validator by name:

```php
use ThreeLeaf\ValidationEngine\Services\ValidatorService;

$passes = app(ValidatorService::class)
    ->runValidatorById('StateAndTimeValidator', ['active_status' => 'Active']);
```

# Citations

- Verified 2026-12-23 against git HEAD — `src/Providers/ValidationServiceProvider.php` loads migrations and configuration, and registers routes only when enabled
- Verified 2026-09-04 against git HEAD — `src/Services/ValidatorService.php`, `src/Services/RuleService.php` call chain
- Verified 2026-12-23 against git HEAD — `src/Models/Validator.php` `rules()` filters on `active_status`, and `allRules()` sets the order
- `composer.json` (`extra.laravel.providers`)
- `database/migrations/2024_10_10_000000_create_validation_engine_tables.php`

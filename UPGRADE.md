# Upgrade from 2.x to 3.0.0

The [changelog](CHANGELOG.md) lists every change. This page gives the steps.

## 1. Upgrade PHP and Laravel

- PHP 8.3.38 or later in the 8.3 series, 8.4.29 or later in the 8.4 series,
  8.5.14 or later in the 8.5 series, or 8.6.1 or later
- Laravel 13

Composer refuses the package on any other version. Then change the constraint of
the package:

```bash
composer require threeleaf/validation-engine:^3.0
```

There is no new migration.

## 2. Use an array for `parameters` in PHP

`Rule::$parameters` is an array. Remove `json_encode()` and `json_decode()`:

```php
// 2.x
Rule::create([/* ... */ 'parameters' => json_encode(['allowedValues' => ['US']])]);
$parameters = json_decode($rule->parameters, true);

// 3.0.0
Rule::create([/* ... */ 'parameters' => ['allowedValues' => ['US']]]);
$parameters = $rule->parameters;
```

`Rule::create()` still accepts a JSON-encoded object. `json_decode()` on the
array fails.

## 3. Send an object to the rules API

Do this only if your application registers `routes/api.php`.

- Send `parameters` as a JSON object, not as a string.
- Send every parameter in each `PUT` and `PATCH` request. An update without
  `parameters` clears the stored value.
- Expect `422` for a parameter name that the rule class does not have.

## 4. Check the stored rules

A data migration is not necessary. Version 3 reads parameters that 2.x encoded
twice. Some rules with bad data stop working instead of giving a wrong result, for
example a rule with an unknown day or timezone. List them after the upgrade, for
example in `php artisan tinker`:

```php
use ThreeLeaf\ValidationEngine\Models\Rule;

Rule::query()->lazyById()->each(function (Rule $rule) {
    try {
        $rule->instantiateRule();
    } catch (Throwable $exception) {
        echo "$rule->rule_id: {$exception->getMessage()}\n";
    }
});
```

Optional: to store every rule in the new format, correct the rules in that list
first, then run:

```php
Rule::query()->lazyById()->each(
    fn (Rule $rule) => $rule->update(['parameters' => $rule->parameters]),
);
```

Make a backup of the `v_rules` table before you change stored rules.

## 5. Check your own rule classes

- A rule class with its own `make()` that takes other names than the constructor
  must override `unknownAttributes()`.
- The rules API runs the constructor of a rule class to check a request. Keep
  constructors free of side effects.
- If your application generates OpenAPI documents from this package, use a
  generator that reads PHP attributes. The package has no docblock annotations now.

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

`Rule::create()` still accepts a JSON-encoded object, and an object or collection with
names. `json_decode()` on the array fails.

## 3. Decide about the HTTP API

The API can change and delete your validation rules, so it is off by default.

**Your application does not include `routes/api.php`.** Do nothing. Version 2.x did not
register the routes, and version 3 does not either. An application that uses only the
models and `ValidatorService` is in this group. So is ThreeLeaf.com: on 23 December
2026, its route files do not include this package, so it needs no route change.

**Your application includes `routes/api.php`.** Do these two steps.

First, check the route group of the include. It must contain one of these, directly, through
an alias or in a middleware group:

- `auth`, `auth.basic` or `can`, for example `auth:sanctum`. An own subclass of Laravel's
  `Authenticate` counts when it overrides `redirectTo()` only.
- your own middleware class that refuses requests without permission. Create
  `config/validation-engine.php` **before** you install version 3, name the class there, and
  then run `php artisan config:clear`:

```php
<?php

return [
    'routes' => [
        'protecting_middleware' => [App\Http\Middleware\EnsureAdmin::class],
    ],
];
```

Otherwise the application does not start, Artisan commands included, and a `LogicException`
gives the reason. If this happens with the file in place, an old configuration cache is the
cause: delete `bootstrap/cache/config.php`. Middleware that `withoutMiddleware()` removes does not count.

Second, clear the route cache immediately after you install version 3:

```bash
php artisan route:clear
```

A route cache from version 2.x keeps the old routes, with the middleware that they had
then. Version 3 cannot check those routes. Without this step, routes that had no
protection stay open.

To let the package register the routes instead, remove the include and publish the
configuration:

```bash
php artisan vendor:publish --tag=validation-engine-config
```

```php
// config/validation-engine.php
'routes' => [
    'enabled' => true,
    'prefix' => 'api',
    'middleware' => ['api', 'auth:sanctum', 'can:manage-validation'],
],
```

Define the ability `manage-validation` in your application. Until you do, `can:` refuses
every request. Do not keep the include and the setting together: the routes are then
registered twice. If you cache routes, run `php artisan route:cache` after a change.

The names of the routes that the package registers start with `validation-engine.`, for
example `route('validation-engine.rules.index')`. The names of your own include do not
change.

The form requests have no `authorize()` method now. Remove `parent::authorize()` from a
subclass.

## 4. Send an object to the rules API

Do this only if your application uses the HTTP API.

- Send `parameters` as a JSON object, not as a string.
- Send every parameter in each `PUT` and `PATCH` request. An update without
  `parameters` clears the stored value.
- Expect `422` for a parameter name that the rule class does not have.
- Send a validator `description` of at most 255 characters. The column holds 255 characters,
  as in 2.x, so there is no migration. SQLite does not check the length: when such a row has a
  longer text, shorten it before you update the validator through the API.
- Expect an object in every response too, also for a rule from 2.x. Remove
  `JSON.parse(rule.parameters)` from your client.
- Text in `parameters`, and the data that you send to `/validators/validate`, is used as you
  send it. The API does not remove spaces, and an empty string stays an empty string. This applies to a JSON body
  only: Laravel changes the text of form fields before the package reads them.

## 5. Check the stored rules

A data migration is not necessary. Version 3 reads parameters that 2.x encoded
twice. Some rules with bad data stop working instead of giving a wrong result:

- a rule with a parameter name that its class does not have, for example `dayOfWeek` for
  `DaysOfWeekRule`, which needs `daysOfWeek`
- a rule with an unknown day or timezone
- a time rule with a start or end that is not in the format `HH:MM`. Write `09:00` for `9am`
  and for `09:00:00`, and `23:59` for `24:00`.

`ValidatorService` throws an exception when it evaluates such a rule. List the rules
immediately after the upgrade, for example in `php artisan tinker`. The message names the
unknown parameters, or gives the first wrong value:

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

The list does not contain time rules with a one-digit hour or with spaces, such as `9:00` or
`" 09:00"`. They work, but version 2.x compared them as text and gave wrong results, so their
results change. Find them with this query, and check that each time is the one that you want:

```php
Rule::query()->get()->filter(
    fn (Rule $rule) => preg_match('/"(\s*\d:\d\d\s*|\s+\d\d:\d\d\s*|\d\d:\d\d\s+)"/', json_encode($rule->parameters)),
);
```

`OneOfRule` and `NoneOfRule` read text such as `[a]` as a pattern, as in 2.x. See
[Rule Types](docs/knowledge/features/rule-types.md).

Optional: to store every rule in the new format, correct the rules in that list
first, then run:

```php
Rule::query()->lazyById()->each(
    fn (Rule $rule) => $rule->update(['parameters' => $rule->parameters]),
);
```

Make a backup of the `v_rules` table before you change stored rules.

## 6. Check the inactive rules and the order

Version 2.x stored `active_status` and `order_number` for the rules of a validator, but
did not use them. Version 3 does, so a validator can give another result for the same
data:

- An inactive rule is skipped. Data that only an inactive rule refused is now accepted.
- The rules run in the order of `order_number`. The first failure ends the evaluation,
  so another rule can now be the one that fails or raises an error.
- A validator without an active rule accepts nothing. In 2.x, a validator without rules
  accepted all data.

List the rules that version 3 skips and the validators that it refuses, before the upgrade or after it:

```php
use Illuminate\Support\Facades\DB;

/* Rules that version 3 skips */
DB::table('v_validator_rules')->where('active_status', 'Inactive')->get();

/* Active validators that version 3 always refuses */
DB::table('v_validators')
    ->where('active_status', 'Active')
    ->whereNotExists(fn ($query) => $query->from('v_validator_rules')
        ->whereColumn('v_validator_rules.validator_id', 'v_validators.validator_id')
        ->where('v_validator_rules.active_status', 'Active'))
    ->pluck('name');
```

Set a rule to `Active` when the validator must continue to use it. The example in the
2.x README stored its rule as `Inactive`, so check the rules of an application that
copied it.

`Validator::rules()` now contains the active rules only. Code that shows or changes the
rules of a validator must use `allRules()`. On `rules()`, `detach()` and
`updateExistingPivot()` ignore an inactive rule, and `attach()` and `sync()` fail with a
unique constraint error for one:

```php
// 2.x
$validator->rules()->detach();

// 3.0.0
$validator->allRules()->detach();
```

Both relations have an order now. Call `reorder()` before `chunkById()`, `lazyById()` or
a bulk `delete()`, for example `$validator->allRules()->reorder()->chunkById(...)`.
Otherwise the ID methods can leave rules out.

## 7. Check your own rule classes

- A rule class with its own `make()` that takes other names than the constructor
  must override `unknownAttributes()`. Otherwise the API and the stored rules of that class
  are refused.
- The rules API runs the constructor of a rule class to check a request. Keep
  constructors free of side effects.
- If your application generates OpenAPI documents from this package, use a
  generator that reads PHP attributes. The package has no docblock annotations now.

# Upgrade from 2.x to 3.0.0

The [changelog](CHANGELOG.md) lists every change. This page gives the steps.

## 1. Upgrade PHP and Laravel

- PHP 8.3.38 or later in the 8.3 series, 8.4.29 or later in the 8.4 series,
  8.5.14 or later in the 8.5 series, or 8.6.1 or later
- Laravel 13

Composer refuses the package on any other version. If your `composer.json` sets
`config.platform.php`, give the full number, for example `8.3.38`: Composer reads `8.3` as
8.3.0. Then change the constraint of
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

`Rule::create()` still accepts a JSON-encoded object, and a collection, `Arrayable`,
`JsonSerializable` or `stdClass` object with names. It refuses an object of another class:
version 2.x stored its public properties. `json_decode()` on the array fails.

`ValidatorService::runValidatorById()` looks for a UUID as an ID first, and then for the name.
A UUID without hyphens is read as a name, so send the ID with hyphens.

## 3. Decide about the HTTP API

The API can change and delete your validation rules, so it is off by default.

**Your application does not include `routes/api.php`.** Do nothing. Version 2.x did not
register the routes, and version 3 does not either. An application that uses only the
models and `ValidatorService` is in this group.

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
cause: delete `bootstrap/cache/config.php`. Middleware that `withoutMiddleware()` removes does not
count.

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
- Expect `rule_type` without a leading backslash in the responses for new and changed rules.
- Expect `422` for a `name`, `description` or `attribute` that contains a NUL character inside the
  text. A stored validator with such a name is found through the API by its ID only.
- Expect an object in every response too, also for a rule from 2.x. Remove
  `JSON.parse(rule.parameters)` from your client.
- Text in `parameters`, and the data that you send to `/validators/validate`, is used as you
  send it. In 2.x, Laravel first removed spaces, line ends and other characters that it trims
  from the data, and changed an empty string to `null`. This applies to a JSON body only:
  Laravel still changes form fields, and a key in the query string of a JSON request.
- **Check each `NoneOfRule`.** It can now accept a value that it refused in 2.x, because the
  value keeps the characters around the text:

    - The fixed text `admin` accepts `" admin "` and `"admin\n"`, and the pattern `/^admin$/`
      accepts `" admin "`. Use a pattern without anchors: `/admin/` refuses each text that
      contains `admin`.
    - The entry `null` accepts `""`, and the pattern `/^$/` accepts `" "`. Use the pattern
      `/^[\s\p{Z}\p{C}]*$/u`. It refuses a missing value, an empty text, and a text of spaces,
      line ends and other separator or control characters only.

    Escape special characters when you write a fixed text as a pattern, for example with
    `'/' . preg_quote($text, '/') . '/'`: `N/A` becomes `/N\/A/`. In a JSON text, write each
    backslash twice: `"/N\\/A/"`. A pattern that is not valid,
    such as `/N/A/`, is a fixed text and refuses nothing else. Test each new rule with a value
    that it must refuse. If you know all permitted values, use `OneOfRule` with fixed texts: it
    refuses padded text.

- If middleware of your application sets a trusted value in the request, use a key that a
  client cannot send, or refuse a request that contains the key. When a client sends the same
  value with spaces, line ends or other characters that Laravel trims around it, the rule
  judges the text of the client, so a rule that refuses exactly this value can accept it.
- Expect `404` for `/validator-rules/{validator_id}/{rule_id}` when a part is not a UUID, and
  `422` for `/validators/validate` without a usable `validator_id`.

## 5. Check the stored rules

A data migration is not necessary. Version 3 reads parameters that 2.x encoded
twice. Some rules with bad data stop working instead of giving a wrong result:

- a rule with a parameter name that its class does not have, for example `dayOfWeek` for
  `DaysOfWeekRule`, which needs `daysOfWeek`
- a rule whose parameters are a list with values, not an object. In 2.x, it used the default
  values.
- a rule with an unknown day or timezone
- a `TimesOfDayRule` with an unknown name in a time range
- an `EnumRule` with `true` or `false` in `allowedValues`, or with a number in another form,
  such as `1.0` or `'01'`, for an enum with integer values. Write the value of the case.
- a time rule with a start or end that is not in the format `HH:MM`. Write `09:00` for `9am`
  and for `09:00:00`, and `23:59` for `24:00`.

`ValidatorService` throws an exception when it evaluates such a rule.
`RuleService::compileRule()` returns `null` for it, and for a class that does not extend
`ValidationEngineRule`: do not read `null` as "no check". List the rules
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

These rules get another result for some data, without a change to the rule:

| Rule                                                           | Data                                                                                                                        | 2.x              | 3.0.0                                                                   |
| -------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ---------------- | ----------------------------------------------------------------------- |
| `NoneOfRule`, pattern                                          | Text that cannot be compared: wrong encoding, or too many steps                                                             | accepted         | refused                                                                 |
| `NoneOfRule`, pattern                                          | A list or an object that is not text                                                                                        | error            | refused                                                                 |
| `OneOfRule`, pattern                                           | A list or an object that is not text                                                                                        | error            | no match with the pattern                                               |
| Both, fixed text                                               | An object that converts to text, such as a `Stringable`                                                                     | equal to no text | equal to the same text                                                  |
| `NoneOfRule`, JSON body of the API                             | A refused text with characters that Laravel trims around it: `" admin "` for `admin` or `/^admin$/`, `""` for `null`        | refused          | **accepted**: see step 4                                                |
| `OneOfRule` and `EnumRule`, JSON body of the API               | A permitted value with such characters around it: `" US "` for `US` or `/^US$/`, `" Active "` for `Active`, `""` for `null` | accepted         | refused: trim the text in the client, and send `null` for an empty text |
| `OneOfRule`, pattern that permits spaces, JSON body of the API | Spaces only: `" "` for `/^[A-Z ]+$/`                                                                                        | refused          | accepted                                                                |
| Day and time rules, JSON body of the API                       | Spaces or line ends only                                                                                                    | the current time | refused                                                                 |
| `EnumRule`                                                     | `true`                                                                                                                      | the value `1`    | refused                                                                 |
| `EnumRule`, integer enum                                       | A number in another form: `1.0`, `1.5`, `' 1'`, `'1e0'`, `'01'`                                                             | the value `1`    | refused                                                                 |
| `EnumRule`                                                     | `0` and `'0'`                                                                                                               | refused          | the case with this value                                                |
| `EnumRule`                                                     | A case name that is not all in upper case: `Hearts` or `hearts` for the case `Hearts`                                       | refused          | accepted                                                                |
| `EnumRule`                                                     | A list with values, or an object that is not a case                                                                         | error            | refused                                                                 |
| `EnumRule`, integer enum                                       | Text that is not a number in any form                                                                                       | error            | the case with this name, or refused                                     |
| `EnumRule`, enum without values                                | A case name                                                                                                                 | error            | accepted                                                                |
| Day and time rules                                             | `false`, an empty list, the text `0`                                                                                        | the current time | refused                                                                 |
| Day and time rules                                             | The number `0`                                                                                                              | the current time | the start of 1970                                                       |
| Day rules                                                      | Text that is not a date, a list with values, or an object that is not a date                                                | error            | refused                                                                 |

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

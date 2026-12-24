# ValidationEngine User Guide

ValidationEngine is a Laravel library. It lets you keep validation rules in the
database instead of in code, so you can change what your application accepts
without a deployment.

This guide is for developers who install the package into a Laravel application.
For internals, see the [Technical Manual](../knowledge/index.md). For release and
operations tasks, see the [DevOps Guide](../devops/README.md).

## Requirements

- PHP 8.3.38 or later in the 8.3 series, 8.4.29 or later in the 8.4 series,
  8.5.14 or later in the 8.5 series, or 8.6.1 or later
- The `pdo` extension
- Laravel 13

Composer refuses an install on an older PHP release, because the older releases
do not have the [PHP security fixes of 17 December 2026](https://www.php.net/archive/2026.php#2026-12-17-1).
Composer also refuses an install in a Laravel 12 application. To upgrade from 2.x,
follow the [upgrade notes](../../UPGRADE.md).

## Install

```bash
composer require threeleaf/validation-engine
```

The service provider is discovered automatically. Run the migrations to create
the three tables:

```bash
php artisan migrate
```

This creates `v_rules`, `v_validators`, and `v_validator_rules`.

## Concepts

There are three pieces:

- A **rule** is one check. It names the field to look at, the rule class to
  apply, and that class's parameters.
- A **validator** is a named group of rules.
- A **validator rule** joins the two, and records the order and whether the link
  is active.

You run a validator against an array of data and get back `true` or `false`.

## Create a validator and a rule

```php
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;
use ThreeLeaf\ValidationEngine\Rules\EnumRule;

$validator = Validator::create([
    'name'          => 'StateAndTimeValidator',
    'description'   => 'Validates state and checks Monday business hours.',
    'active_status' => ActiveStatus::ACTIVE,
]);

$rule = Rule::create([
    'attribute'  => 'active_status',
    'rule_type'  => EnumRule::class,
    'parameters' => [
        'enumClass'     => ActiveStatus::class,
        'allowedValues' => [ActiveStatus::ACTIVE],
    ],
]);

ValidatorRule::create([
    'validator_id'  => $validator->validator_id,
    'rule_id'       => $rule->rule_id,
    'order_number'  => 1,
    'active_status' => ActiveStatus::ACTIVE,
]);
```

The keys inside `parameters` must match the rule class constructor's parameter
names. `EnumRule` takes `$enumClass` and `$allowedValues`, so those are the keys.
Pass an array: do not use `json_encode()`. Leave `parameters` out when the rule
class has a default for every argument.

## Run a validator

Use `ValidatorService`. It accepts either the validator's UUID or its name.

```php
use ThreeLeaf\ValidationEngine\Services\ValidatorService;

$passes = app(ValidatorService::class)->runValidatorById(
    'StateAndTimeValidator',
    ['active_status' => 'Active'],
);
```

The active rules run in the order of their `order_number`, and the first failure ends
the evaluation. Set the `active_status` of a `ValidatorRule` to `Inactive` to switch
off one rule.

The result is `false` in these cases:

- a rule fails
- no active validator matches the name
- the validator has no active rule

Set a validator's `active_status` to `Inactive` to switch it off.

`$validator->rules` contains the active rules only. To manage the rules of a validator,
use `$validator->allRules`, which contains the inactive ones too.

## Available rule types

| Class            | Checks that a value…                         |
| ---------------- | -------------------------------------------- |
| `EnumRule`       | is one of the allowed cases of a given enum  |
| `OneOfRule`      | is in an allowed list                        |
| `NoneOfRule`     | is not in a disallowed list                  |
| `DayOfWeekRule`  | falls on a given day of the week             |
| `DaysOfWeekRule` | falls on one of several days                 |
| `TimeOfDayRule`  | falls in a time range                        |
| `TimesOfDayRule` | falls in one of several time ranges          |
| `DayTimeRule`    | falls on a given day **and** in a time range |

Constructor parameters for each are listed in
[Rule Types](../knowledge/features/rule-types.md).

`OneOfRule` and `NoneOfRule` also accept regular expressions. Text in brackets, such as `[a]`
or `(none)`, is a regular expression too, not a fixed text. Read
[OneOfRule and NoneOfRule](../knowledge/features/rule-types.md#oneofrule-and-noneofrule)
before you use such text.

## Use a rule directly

Rule classes implement Laravel's `ValidationRule` contract, so you can use one
without the database:

```php
use Illuminate\Support\Facades\Validator as LaravelValidator;
use ThreeLeaf\ValidationEngine\Enums\DayOfWeek;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;

$laravelValidator = LaravelValidator::make(
    ['appointment' => '2026-09-07 10:30:00'],
    ['appointment' => [new DayTimeRule(DayOfWeek::MONDAY, '09:00', '17:00')]],
);

$laravelValidator->passes();
```

## Write your own rule type

Extend `ValidationEngineRule` and implement `validate()`:

```php
use Closure;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;

class PostalCodeRule extends ValidationEngineRule
{
    public function __construct(private readonly string $country = 'US')
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->country === 'US' && !preg_match('/^\d{5}(-\d{4})?$/', (string) $value)) {
            $fail('The :attribute is not a valid US postal code.');
        }
    }
}
```

You can then store `PostalCodeRule::class` in a rule row with
`{"country": "US"}` as its parameters.

Keep rule constructors free of I/O. They are built from stored data, so a
constructor with side effects runs whenever the rule is loaded. The HTTP API also
runs the constructor once to check a request. Throw `InvalidArgumentException`
for a bad argument: the API returns its message with status `422`.

The API and stored rules refuse a parameter name that the constructor does not have. If your class
overrides `make()` and takes other names, override `unknownAttributes()` too.

## Optional HTTP API

The package contains a CRUD API. It is **off** by default. To use it, publish the
configuration:

```bash
php artisan vendor:publish --tag=validation-engine-config
```

Then turn the routes on in `config/validation-engine.php`, and name the middleware that
protects them:

```php
'routes' => [
    'enabled' => true,
    'prefix' => 'api',
    'middleware' => ['api', 'auth:sanctum', 'can:manage-validation'],
],
```

`manage-validation` is an example ability. Define it with `Gate::define()` or a
policy in your own application; until you do, `can:` denies every request.

These routes give full read and write access to your validation rules. The application
does not start when they are on and `middleware` does not contain `auth`, `auth.basic` or
`can`, directly or in a group. If your own middleware class protects the routes, name it in
`protecting_middleware` too:

```php
'middleware' => [App\Http\Middleware\EnsureAdmin::class, 'api'],
'protecting_middleware' => [App\Http\Middleware\EnsureAdmin::class],
```

The route names start with `validation-engine.`, for example
`validation-engine.rules.index`. See [Route Protection](../knowledge/security/route-protection.md) and the
[API reference](../knowledge/api/index.md).

## License

GPL-3.0+. See [LICENSE](../../LICENSE).

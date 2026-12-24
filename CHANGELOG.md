# Changelog

This file lists the changes that affect applications that install this package.

## 3.0.0

The [upgrade notes](UPGRADE.md) give the steps from 2.x.

### Breaking changes

- PHP 8.2 is not supported. The package requires PHP 8.3.38 or later in the 8.3
  series, 8.4.29 or later in the 8.4 series, 8.5.14 or later in the 8.5 series,
  or 8.6.1 or later. Composer refuses an install on an older release, because the
  older releases do not have the
  [PHP security fixes of 17 December 2026](https://www.php.net/archive/2026.php#2026-12-17-1).
  Composer compares `config.platform.php` when an application sets it. The value `8.3`
  means 8.3.0, so Composer refuses the package: use the full number, for example `8.3.38`.
- Laravel 12 is not supported. The package requires `laravel/framework` `^13.0`, so
  Composer refuses an install in a Laravel 12 application.
- The API routes are off until the application turns them on with
  `validation-engine.routes.enabled` and names the middleware that protects them.
- `routes/api.php` throws `LogicException` when the route group has no middleware that is
  known to check who sends the request: Laravel's `auth`, `auth.basic` or `can`, or a class
  of the application that `validation-engine.routes.protecting_middleware` names. The check reads the list that
  Laravel runs, with aliases, groups and exclusions resolved. An application that includes
  the file in a group without such middleware does not start. A request to a route that
  loses its protection later, or in a route cache, gets status `500`.
- The routes that the package registers have names that start with `validation-engine.`, for
  example `validation-engine.rules.index`. An own `rules` or `validators` resource of the
  application therefore keeps its names. The names do not change when the application
  includes `routes/api.php` itself.
- `RuleRequest`, `ValidatorRequest` and `ValidatorRuleRequest` have no `authorize()`
  method. It always returned `true`. A subclass that calls `parent::authorize()` fails.
- A validator skips its inactive rules, and evaluates the others in the order of
  `order_number`. Rules with the same number are in the order of their IDs. Version 2.x
  evaluated every rule, in the order that the database returned. Results can change for
  stored data.
- `Validator::rules()` contains the active rules only, also for writes such as
  `detach()` and `sync()`. Use the new `Validator::allRules()` to manage the rules.
- A validator without an active rule accepts nothing: `ValidatorService` returns
  `false`. In 2.x, a validator without rules accepted all data.
- In the rules API, `parameters` is a JSON object. A JSON-encoded string, which
  version 2.x needed, gets a `422` response.
- In the rules API, `parameters` is optional. A missing or `null` value means an
  empty object. `PUT` and `PATCH` replace the rule, so an update without
  `parameters` clears the stored value. Version 2.x kept it.
- `Rule::$parameters` is always an array when the row contains a JSON object. Code
  that calls `json_decode($rule->parameters)` fails: use the array.
- `Rule::create()` and `update()` throw `InvalidArgumentException` when
  `parameters` is a list with values, a number, or text that is not a JSON object. An
  `Arrayable`, `JsonSerializable` or `stdClass` object with names is accepted, as in 2.x.
  Any other object is refused. Version 2.x stored its public properties.
- `POST /validators/validate` judges the data of a JSON body as sent. In 2.x, the input
  middleware of Laravel first removed spaces, line ends and other characters that Laravel
  trims, and changed empty text to `null`. This changes results in both directions:
    - `OneOfRule` with `US` or `/^US$/` accepted ` US ` before, and refuses it now. `EnumRule`
      refuses a value with spaces around it too, and the day and time rules refuse a text of
      spaces, which meant the current time.
    - `NoneOfRule` with `admin` or `/^admin$/` refused ` admin ` before, and **accepts it now**.
      In the same way, the entry `null` accepts an empty text now. The upgrade notes say what
      to do.

  Form fields, and a key in the query string of a JSON request, are still trimmed.
- `Rule::$rule_type` is stored without a leading backslash, and in the letter case that the
  class declares. Version 2.x stored the text as written. Code that compares or searches
  `rule_type` with a leading backslash does not find new rows.
- The responses of the rules API contain `parameters` as a JSON object for every rule. For
  a rule that the 2.x API created, version 2.x returned a JSON-encoded string.
- The rules API returns `422` for a parameter name that the rule class does not have.
  Version 2.x ignored the name.
- A stored rule with such a name throws `InvalidArgumentException`, which gives the name.
  In 2.x, the rule used the default value of the argument with the misspelled name, and
  could accept wrong data. `RuleService::compileRule()` returns `null` for the rule.
- `DaysOfWeekRule` throws `InvalidArgumentException` for an unknown day, and the
  day and time rules do so for a timezone that does not exist. A stored rule with
  such a value stops working. In 2.x, a list with one unknown day still accepted
  the days before it, and `TimeOfDayRule` refused every value.
- `TimeOfDayRule`, `DayTimeRule` and `TimesOfDayRule` throw `InvalidArgumentException` for
  a start or end that is not a time from `00:00` to `23:59` in the format `HH:MM`, for example
  `9am`, `09:00:00` or `24:00`. A stored rule with such a value stops working.
- These rules read `9:00` as `09:00`, and ignore spaces around a time. Version 2.x compared the
  times as text, so a stored rule with a one-digit hour or a space accepted and refused the wrong times. Its results change.
- `TimesOfDayRule` throws `InvalidArgumentException` for an unknown name in a time range.
- `NoneOfRule` refuses a value that it cannot compare with a pattern: a list or an object,
  text with an encoding that is wrong for the pattern, and text for which the pattern needs
  too many steps. In 2.x, the rule accepted such text.
- `EnumRule` refuses `true` and `false`. Version 2.x read `true` as the value `1`. A rule with
  a boolean in `allowedValues` throws `InvalidArgumentException`.
- `EnumRule` accepts for an enum with integer values only the integer and its plain decimal
  text, for example `1` and `'1'`. Version 2.x also accepted `1.0`, `1.5`, `' 1'`, `'1e0'` and
  `'01'` as the value `1`. A rule with such a value in `allowedValues` throws
  `InvalidArgumentException`.
- `OneOfRule` and `NoneOfRule` compare an object that converts to text, such as a Laravel
  `Stringable`, with a fixed text. In 2.x, it was equal to no text.
- The day and time rules refuse `false`, an empty list and the text `0`. Version 2.x read
  them as the current time. The number `0` is the start of 1970, as other numbers are
  timestamps. A missing value still means the current time.
- The API refuses a validator `description` of more than 255 characters with `422`. The
  column holds 255. Version 2.x permitted 1000, and MariaDB, MySQL in strict mode and
  PostgreSQL then answered `500`.
- `ValidatorService::runValidatorById()` looks for an ID first, and then for a name. Text that
  is not a UUID with hyphens is compared with the name only.
- The paths `/validator-rules/{validator_id}/{rule_id}` answer `404` when one part is not a
  UUID.
- A stored rule whose parameters are a list with values throws
  `InvalidArgumentException`. In 2.x, a list that was encoded once was ignored, and
  the rule used its defaults.
- `EnumRule` matches a case name whatever its letter case. Version 2.x matched only
  names in upper case, so a stored rule for `case Hearts = 'H'` now also accepts
  `hearts`.
- A rule class of your application with its own `make()` that takes other names than
  the constructor must override `unknownAttributes()`. Otherwise the API refuses
  those names, and stored rules of the class stop working.
- The OpenAPI descriptions are PHP attributes. A generator that reads only docblock
  annotations does not find them.
- `RuleService::compileRule()` returns `null` for a class that does not extend
  `ValidationEngineRule`.

### Fixed

- The rules API stores the text in `parameters` as the client sent it in a JSON body. The
  input middleware of Laravel, which trims text and changes empty text to `null`, does not
  change it.
- `RuleService::compileRule()` uses the `make()` method of a rule class that has its own.
- The API routes always resolve `{rule}` and `{validator}`. In 2.x, a route group
  without the `api` middleware gave the controllers an empty model.
- `POST`, `PUT` and `PATCH` on the rules API return `422`, not `500`, for a
  `rule_type` that is not a concrete rule class and for `parameters` that the rule
  class refuses.
- A rule that the API creates can be evaluated. Version 2.x encoded the parameters
  twice. Rows that 2.x stored that way load correctly.
- `DayOfWeekRule` and `DayTimeRule` can be built from stored parameters: the value
  of an enum case, for example `Monday`, is converted to the case.
- `EnumRule` works with an enum that has no values, and refuses a list, or text for an
  enum with integer values, instead of raising an error.
- `runValidatorById()` finds a validator by its name on PostgreSQL. Version 2.x raised an
  error there.
- `POST /validators/validate` returns `422`, not `500`, when `validator_id` is missing or is
  not text. The validators and validator rules APIs return `422` for a list in place of a
  value, for an `order_number` above 2147483647, and for a `name` or `description` that is
  not UTF-8 text or contains a NUL character. The rules API does so for `attribute`. A stored validator with a
  NUL character in its name is found through the API by its ID only.
- `EnumRule` accepts a case with the value `0`.
- `DayOfWeekRule`, `DaysOfWeekRule` and `DayTimeRule` refuse a value that is not a date.
  Version 2.x raised an error.
- A time range of `TimesOfDayRule` does not need a `timezone`. The default is `UTC`.
- `OneOfRule` refuses a list or an object that it compares with a pattern. Version 2.x raised
  an error.
- `POST /validators/validate` returns the documented `500` body for every error.
- `POST /validator-rules` does not return an `id` that does not exist.
- The OpenAPI schemas agree with the responses, `created_at` and `updated_at`
  included.

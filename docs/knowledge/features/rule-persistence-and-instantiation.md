---
type: Feature
title: Rule Persistence and Instantiation
description: How a v_rules row becomes a live rule object through ClassCast and ParametersCast, instantiateRule, and the reflection-based make factory.
resource: src/Casts/ClassCast.php
tags: [rules, eloquent, casts, reflection]
timestamp: 2026-12-23T00:00:00Z
---

# Schema

A rule is stored as data and rebuilt as an object. Four pieces do the work. The
row itself is described in [`v_rules`](/data/models/rules-table.md); the classes
it can name are listed in [Rule Types](/features/rule-types.md); the security
bound on that class set is
[Rule Class Instantiation](/security/rule-class-instantiation.md).

## 1. `ClassCast` — on write

`ClassCast` implements `CastsAttributes` and is applied to `Rule::$rule_type` as
`ClassCast::class . ':' . ValidationEngineRule::class`. The cast argument becomes
the constructor's `$classType`.

- The constructor rejects a `$classType` that is not an existing class,
  interface, or trait.
- `set()` rejects a value that is not an existing class, then rejects a value
  that does not extend, implement, or use `$classType`.
- `set()` returns the class name as PHP declares it: no leading backslash, and the
  declared letter case. PHP finds a loaded class whatever the letter case, but an
  autoloader on a case-sensitive file system does not.
- `get()` returns the stored string unchanged. The cast is a write-side guard,
  not a hydrator.

Both rejections throw `InvalidArgumentException`.

## 2. `ParametersCast` — the parameters column

`ParametersCast` replaces the Laravel `json` cast on `Rule::$parameters`.

- `set()` stores one JSON object. It accepts an array with names as keys, `null`
  (no parameters), or a JSON-encoded object, which it does not encode again. It
  converts an `Arrayable`, `JsonSerializable` or `stdClass` object first, so the
  result of `toArray()` can be stored again. It throws `InvalidArgumentException` for
  a list, a number or other text.
- An empty array is stored and serialized as `{}`. The `json` cast writes `[]`.
- `get()` returns an array. When the column contains a JSON string that contains
  an object, `get()` decodes it a second time.

The second decode is for rows from version 2.x. The 2.x API, and the 2.x README
example, encoded the parameters twice. Those rows load without a data migration,
and the next save of `parameters` gives them the current encoding. Text that is
not JSON is returned as it is. An empty array in its place is not safe: a
`DayTimeRule` without parameters accepts every value.

## 3. `Rule::instantiateRule()` — on read

```php
public function instantiateRule(): ValidationEngineRule
```

It checks `rule_type` with `Rule::isRuleClass()`, which accepts only a concrete
subclass of `ValidationEngineRule`, and checks that `parameters` has names. A list
has none, and `make()` would ignore its values. It also checks with
`unknownAttributes()` that the class has each name. A misspelled name would otherwise
give the argument its default value, and the defaults of the day and time rules accept
everything. It throws `InvalidArgumentException` when a check fails, then calls
`$this->rule_type::make($this->parameters)`.

The class check is deliberately repeated here, because a row can reach the database
without passing through the cast — a raw insert, a seeder, or a direct query.

## 4. `ValidationEngineRule::make()` — the factory

`make(array $attributes): static` builds the instance by reflection:

1. Read the constructor's parameter list.
2. For each parameter, take `$attributes[$name]` when that **key** is present.
3. Otherwise use the parameter's default value.
4. Otherwise throw `InvalidArgumentException("Missing required attribute: $name")`.

A class with no constructor is built with `new $class()`. A `ReflectionException`
is re-thrown as `InvalidArgumentException`.

The consequence worth remembering: **the JSON keys in `parameters` must match
the constructor parameter names exactly.** Renaming a constructor parameter is a
breaking change for every stored row that names it.

JSON has no enums, so `make()` first calls `castAttributes()`. For a parameter
whose type is a backed enum, it converts a string or an integer to the case with
that value. `'Monday'` becomes `DayOfWeek::MONDAY`. An unknown value throws
`InvalidArgumentException`. All other values are passed through untouched. An
enum inside an array argument is the work of the constructor, as in `EnumRule`
and `DaysOfWeekRule`.

`make()` ignores a key that is not a constructor parameter. The API and
`instantiateRule()` refuse such a key, see `unknownAttributes()`.

## A second path: `RuleService::compileRule()`

`compileRule()` builds the rule through the Laravel container with
`Container::getInstance()->makeWith()`, and returns `null` after logging when
anything throws. It uses the same checks and the same enum conversion. For a class that
overrides `make()`, it calls `instantiateRule()`, because the container knows the constructor
only. It is a separate,
exception-swallowing path and is not what `validateRules()` uses;
`validateRules()` calls `instantiateRule()`.

# Examples

```php
$rule = Rule::create([
    'attribute'  => 'day',
    'rule_type'  => DaysOfWeekRule::class,
    'parameters' => ['daysOfWeek' => [DayOfWeek::MONDAY], 'timezone' => 'UTC'],
]);

$rule->instantiateRule()->isValidFor('2026-09-07');
```

# Citations

- Verified 2026-12-23 against git HEAD — `src/Casts/ClassCast.php` `get()` returns the raw value; `set()` performs both checks and returns the declared name
- Verified 2026-12-23 against git HEAD — `src/Casts/ParametersCast.php` reads both encodings and writes one
- Verified 2026-12-23 against git HEAD — `src/Models/Rule.php` `instantiateRule()` repeats the class check before calling `make()`
- Verified 2026-09-04 against git HEAD — `ValidationEngineRule::make()` matches by parameter name and falls back to defaults
- Verified 2026-09-04 against git HEAD — `src/Services/RuleService.php` `compileRule()` uses the container and returns null on failure
- `tests/Unit/Casts/ClassCastTest.php`
- `tests/Feature/Models/RuleTest.php`

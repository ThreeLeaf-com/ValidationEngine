---
type: Feature
title: Rule Types
description: The eight concrete ValidationEngineRule subclasses, their constructor parameter names, and their default values.
resource: src/Rules/ValidationEngineRule.php
tags: [rules, validation, enum, time]
timestamp: 2026-12-23T00:00:00Z
---

# Schema

Every rule class extends the abstract `ValidationEngineRule`, which implements
Laravel's `ValidationRule` contract plus `Arrayable`, `ArrayAccess`,
`JsonSerializable`, and `Jsonable`.

A subclass must implement one method:

```php
abstract public function validate(string $attribute, mixed $value, Closure $fail): void;
```

The base class adds `isValidFor(mixed $value): bool`, which calls `validate()`
with the literal attribute name `'attribute'` and a closure that records
failure. It returns `true` when the closure was never called. This is the method
the [service layer](/architecture/system-overview.md) uses.

The base class stores state in a `protected array $attributes` and exposes it
through `__get`/`__set`, array access, `toArray()`, and `toJson()`.

## The eight classes

Constructor parameter **names** matter: `make()` matches stored `parameters`
keys against them by name. See
[Rule Persistence and Instantiation](/features/rule-persistence-and-instantiation.md).

| Class            | Constructor parameters                                                                                                          |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| `EnumRule`       | `string $enumClass`, `array $allowedValues = []`                                                                                |
| `OneOfRule`      | `array $allowedValues`                                                                                                          |
| `NoneOfRule`     | `array $disallowedValues`                                                                                                       |
| `DayOfWeekRule`  | `DayOfWeek $dayOfWeek`, `string $timezone = 'UTC'`                                                                              |
| `DaysOfWeekRule` | `array $daysOfWeek = [DayOfWeek::ALL]`, `string $timezone = 'UTC'`                                                              |
| `TimeOfDayRule`  | `?string $startTime = null`, `?string $endTime = null`, `?string $timezone = null`                                              |
| `TimesOfDayRule` | `array $timeRanges`                                                                                                             |
| `DayTimeRule`    | `DayOfWeek $dayOfWeek = DayOfWeek::ALL`, `string $startTime = '00:00'`, `string $endTime = '23:59'`, `string $timezone = 'UTC'` |

### EnumRule

Checks that a value is a case of `$enumClass` and is in `$allowedValues`. When
`$allowedValues` is empty, every value fails. The constructor throws
`InvalidArgumentException` when `$enumClass` is not an enum, or when an entry in
`$allowedValues` does not resolve to a case of it.

`EnumRule` accepts a case, a backing value, or a case **name** in any letter case,
and converts
through `convertToEnum()` and `convertToEnumByName()`.

For an enum with integer values, only the integer and its plain decimal text are a value:
`1` and `'1'`, but not `1.0`, `' 1'` or `'01'`. A case with the value `0` is a case like others. An empty text, a boolean and a list are
never a case.

### OneOfRule and NoneOfRule

An entry of the list is a fixed value or a regular expression. A fixed value must be equal in
type and content. `OneOfRule` accepts a value that is equal to an entry or matches a pattern,
and `NoneOfRule` refuses it.

**Text is a pattern when PHP can read it as one.** PHP accepts brackets as delimiters, so
these texts are patterns, not fixed text:

| Entry    | Matches                         |
| -------- | ------------------------------- |
| `[a]`    | each value that contains `a`    |
| `(none)` | each value that contains `none` |
| `/home/` | each value that contains `home` |
| `#1#`    | each value that contains `1`    |

To mean the text itself, write a pattern with escaped characters and both anchors, for
example `/^\[a\]$/D` for `[a]`. `preg_quote()` escapes a text. A pattern without anchors
matches a part of the value.

Text that looks like a pattern but is not valid, for example `/[/`, is a fixed text. The
rule does not report it, so test each pattern.

A pattern reads a number as text, `true` as `1`, and `false` or a missing value as an empty
text, as PHP converts them and as in version 2.x. PHP cannot compare
some values with a pattern: a list or an object, text that is not UTF-8 with a `/u` pattern,
and text for which the pattern needs more steps than `pcre.backtrack_limit` or the JIT stack
permits. `NoneOfRule` refuses such a value, because it cannot show that the value is permitted.
For `OneOfRule`, the value does not match the pattern.

### Days and timezones

`DaysOfWeekRule` accepts cases of `DayOfWeek` or their values. `DaysOfWeekRule`,
`DayOfWeekRule` and `TimeOfDayRule` throw `InvalidArgumentException` for a
timezone that does not exist, and `DaysOfWeekRule` also does so for an unknown
day.

The day and time rules evaluate a date object, a date as text or a Unix timestamp. A missing
value or an empty text means the current time. A timestamp is a number, not text. A date is any
text that Carbon can read, `tomorrow` included. The rules refuse every other value.

### DayTimeRule

A composite. It builds a `DayOfWeekRule` and a `TimeOfDayRule` internally and
calls both in `validate()`. Its `toArray()` merges the two children's arrays, so
the serialized form is flat.

With no arguments it accepts every day and the full `00:00`–`23:59` range —
in effect, always valid.

### Time rules

`TimeOfDayRule` takes a single start/end pair. `TimesOfDayRule` takes an array of
ranges and overrides `toArray()` to serialize them. A range has a `startTime`, an
`endTime` and optionally a `timezone`.

A start or end has the format `HH:MM`, from `00:00` to `23:59`. `9:00` becomes `09:00`. Other
text throws `InvalidArgumentException`. Both limits are part of the range: `17:00` includes
`17:00:59`. A range over midnight, with a start after the end, accepts nothing. Use
`TimesOfDayRule` with two ranges for it.

`TimeOfDayRule` defaults all three parameters to `null`, unlike `DayTimeRule`,
which supplies concrete string defaults.

# Examples

```php
use ThreeLeaf\ValidationEngine\Enums\DayOfWeek;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;

$rule = new DayTimeRule(DayOfWeek::MONDAY, '09:00', '17:00', 'America/New_York');

$rule->isValidFor('2026-09-07 10:30:00');
```

The same rule built from stored parameters:

```php
DayTimeRule::make([
    'dayOfWeek' => 'Monday', // or DayOfWeek::MONDAY
    'startTime' => '09:00',
    'endTime'   => '17:00',
    'timezone'  => 'America/New_York',
]);
```

# Citations

- Verified 2026-09-04 against git HEAD — constructor signatures of all eight classes in `src/Rules/`
- Verified 2026-12-23 against git HEAD — `EnumRule::validate()` fails when `allowedValues` is empty
- Verified 2026-09-04 against git HEAD — `ValidationEngineRule::isValidFor()` passes the literal `'attribute'` name
- Verified 2026-09-04 against git HEAD — `DayTimeRule` composes `DayOfWeekRule` and `TimeOfDayRule` and merges `toArray()`
- `tests/Unit/Rules/`, `tests/Feature/Rules/`

---
type: API Endpoint Group
title: Rules Endpoints
description: apiResource CRUD over the v_rules table, with route-model binding on the rule UUID.
resource: src/Http/Controllers/Api/RuleController.php
tags: [api, rest, rules]
timestamp: 2026-12-23T00:00:00Z
---

# Schema

Declared as `Route::apiResource('rules', RuleController::class)`, which produces
the five standard REST operations. `PUT` and `PATCH` do the
same thing. Paths below omit the host application's own prefix.

| Method         | Path            | Controller method | Success response         |
| -------------- | --------------- | ----------------- | ------------------------ |
| `GET`          | `/rules`        | `index`           | `200` with all rules     |
| `POST`         | `/rules`        | `store`           | `201` with the new rule  |
| `GET`          | `/rules/{rule}` | `show`            | `200` with the rule      |
| `PUT`, `PATCH` | `/rules/{rule}` | `update`          | `200` with the rule      |
| `DELETE`       | `/rules/{rule}` | `destroy`         | `204` with an empty body |

`index` returns `Rule::all()` with no pagination and no filter.

`{rule}` is resolved by Laravel route-model binding on the `rule_id` primary key.
An unknown UUID therefore produces `404` before the controller method runs.

## Request validation

`store` and `update` both take `RuleRequest`:

| Field        | Required | Contract                                                                      |
| ------------ | -------- | ----------------------------------------------------------------------------- |
| `attribute`  | yes      | A string of at most 255 characters                                            |
| `rule_type`  | yes      | The name of a concrete class that extends `ValidationEngineRule`, at most 255 |
| `parameters` | no       | A JSON object with the constructor arguments of that class, by parameter name |

A body that does not agree with the contract gets `422`, and the error names the
field. Nothing is stored. Send `Accept: application/json`: without it, Laravel
answers a refused body with a redirect.

### `parameters`

- The value is a JSON object. A JSON-encoded string, a list or a number gets `422`.
- A missing or `null` value means an empty object. The field is optional because
  some rule types, for example `DayTimeRule`, have a default for every argument.
  An empty list (`[]`) also means an empty object, because PHP encodes an empty
  array that way.
- `PUT` and `PATCH` replace the rule. An update without `parameters` therefore
  sets them to the empty object. It does not keep the stored value.
- An unknown parameter name gets `422`. A misspelled name would otherwise give a rule
  with the default value.
- An empty string in place of the object gets `422`.
- Laravel's `TrimStrings` and `ConvertEmptyStringsToNull` middleware changes text deep
  inside an array, and `""` and `null` are different values for `OneOfRule` and `NoneOfRule`.
  `RawJsonBody` undoes these two changes: it compares each value with the raw JSON body. A
  value that middleware of the application set, changed or removed stays as it is, unless it
  is equal to the trimmed text of the client. The text
  of form fields cannot be recovered, so send JSON.
- An enum argument takes the value of the case, for example `"Monday"`.

After the field checks, `RuleRequest` builds the rule once with
`ValidationEngineRule::make()`. When the constructor refuses the arguments, the
response is `422` on `parameters`. Examples are a missing required argument, an
enum that does not exist and a timezone that does not exist. A rule that the API
accepts can therefore be instantiated.

### `rule_type`

`Rule::isRuleClass()` makes the check. The API stores the class name as PHP
declares it, without a leading backslash. See
[Rule Class Instantiation From Stored Data](/security/rule-class-instantiation.md).

## Response

A rule contains `rule_id`, `attribute`, `rule_type`, `parameters`, `created_at`
and `updated_at`. `parameters` is always an object, `{}` when it is empty. The
one exception is a row from version 2.x that holds no object, for example text
that is not JSON, or a list. The response contains that value, so that a client can
find and correct the rule.

# Examples

```bash
curl -X POST http://localhost/api/rules \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -d '{
        "attribute": "active_status",
        "rule_type": "ThreeLeaf\\ValidationEngine\\Rules\\EnumRule",
        "parameters": {
          "enumClass": "ThreeLeaf\\ValidationEngine\\Enums\\ActiveStatus",
          "allowedValues": ["Active"]
        }
      }'
```

# Citations

- Verified 2026-09-04 against git HEAD — `routes/api.php` declares `apiResource('rules', ...)`
- Verified 2026-09-04 against git HEAD — `src/Http/Controllers/Api/RuleController.php` returns 201 on store and 204 on destroy
- Verified 2026-12-23 against git HEAD — `src/Http/Requests/RuleRequest.php` field rules and the trial instantiation
- `tests/Feature/Http/Controllers/Api/RuleInputTest.php`
- `tests/Feature/OpenApi/OpenApiSchemaTest.php`
- `tests/Feature/Http/Controllers/Api/RuleControllerTest.php`

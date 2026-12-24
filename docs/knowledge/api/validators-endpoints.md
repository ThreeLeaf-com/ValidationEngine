---
type: API Endpoint Group
title: Validators Endpoints
description: apiResource CRUD over v_validators plus the POST /validators/validate action that runs a validator against a data payload.
resource: src/Http/Controllers/Api/ValidatorController.php
tags: [api, rest, validators, validation]
timestamp: 2026-12-23T00:00:00Z
---

# Schema

| Method         | Path                      | Controller method | Success response             |
| -------------- | ------------------------- | ----------------- | ---------------------------- |
| `GET`          | `/validators`             | `index`           | `200` with all validators    |
| `POST`         | `/validators`             | `store`           | `201` with the new validator |
| `GET`          | `/validators/{validator}` | `show`            | `200` with the validator     |
| `PUT`, `PATCH` | `/validators/{validator}` | `update`          | `200` with the validator     |
| `DELETE`       | `/validators/{validator}` | `destroy`         | `204` with an empty body     |
| `POST`         | `/validators/validate`    | `doValidation`    | `200` or `422`, see below    |

`ValidatorController` takes a `ValidatorService` through its constructor. The
validator rows these routes manage are described in
[`v_validators`](/data/models/validators-table.md), and the host
application protects the routes — see [Route Protection](/security/route-protection.md).

## Route order

`Route::post('/validators/validate', ...)` is declared **after**
`Route::apiResource('validators', ...)` in `routes/api.php`. The resource route
`POST /validators` does not collide with `POST /validators/validate`, because the
two paths differ in segment count.

## The validate action

`doValidation` reads `validator_id` from the request body, then passes the
**whole request body** as the data to validate. The `validator_id` field is
therefore also present in the validated data.

The data of a JSON body is judged as the client sent it. Laravel's `TrimStrings` and
`ConvertEmptyStringsToNull` middleware does not change it, because `RawJsonBody` undoes their
changes. A rule therefore gives the same result through the API and in PHP. A value that
middleware of the application set or removed stays. Form fields, and a key in the query
string of a JSON request, keep the changes of the middleware.

`NoneOfRule` therefore does not refuse a refused text with spaces or line ends around it: the
entries `admin` and `/^admin$/` accept `" admin "`. Use a pattern without anchors, such as
`/admin/`, or a list of permitted values with `OneOfRule`. Escape a fixed text with
`preg_quote()` when you make a pattern of it: a pattern that is not valid is a fixed text.

There is one exception. When the client sends the value that your middleware sets, with
spaces, line ends or other characters that Laravel trims around it, the rule judges the text
of the client. When your middleware sets `null`
and the client sends blank text, the rule judges the blank text. The package cannot tell
these cases apart. A rule that refuses exactly the value of your middleware can then accept
the request. An application that sets a trusted value must therefore use a key that a client
cannot send, or refuse a request that contains the key.

`runValidatorById` looks for an active validator with this ID, and then for one with this
name. Text that is not a UUID with hyphens is compared with the name only, because PostgreSQL raises an
error when it compares a UUID column with other text.

| Outcome                                                         | Status | Body                                                   |
| --------------------------------------------------------------- | ------ | ------------------------------------------------------ |
| Validator found and all rules pass                              | `200`  | `{"success": true}`                                    |
| A rule fails, no active validator matches, or no rule is active | `422`  | `{"success": false}`                                   |
| Any exception is thrown                                         | `500`  | `{"success": false, "error": "Internal Server Error"}` |

A `422` therefore does not distinguish "the data is invalid" from "no such
validator" or "no active rule". The exception path logs the message with `Log::error` and returns a
generic string rather than the exception text.

`doValidation` uses the base `Request` class, so it applies no form-request
validation of its own. A missing `validator_id`, or one that is not an integer or UTF-8 text without a NUL character, gets
`422` with `{"success": false}`.

## Request validation for CRUD

`store` and `update` take `ValidatorRequest`:

| Field         | Rules                                                             |
| ------------- | ----------------------------------------------------------------- |
| `name`        | `bail`, `required`, `string`, `max:255`, unique on `v_validators` |
| `description` | `bail`, `nullable`, `string`, `max:255`                           |

Both limits are the lengths of the columns. Text that is not UTF-8 or
contains a NUL character gets `422` too.

On `PUT` or `PATCH` the uniqueness rule is rebuilt with `->ignore($validatorId)`,
taken from the `validator` route parameter, so a validator can keep its own name
on update.

# Examples

```bash
curl -X POST http://localhost/api/validators/validate \
  -H 'Content-Type: application/json' \
  -d '{"validator_id": "StateAndTimeValidator", "active_status": "Active"}'
```

# Citations

- Verified 2026-09-04 against git HEAD — `src/Http/Controllers/Api/ValidatorController.php` `doValidation` status codes 200/422/500
- Verified 2026-09-04 against git HEAD — `doValidation` passes `$request->all()` as the data payload
- Verified 2026-09-04 against git HEAD — `src/Http/Requests/ValidatorRequest.php` rebuilds the unique rule with `ignore()` on PUT/PATCH
- Verified 2026-09-04 against git HEAD — `routes/api.php` declares `validate` after the resource routes
- `tests/Feature/Http/Controllers/Api/ValidatorControllerTest.php`

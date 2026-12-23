---
type: Security Control
title: Route Protection
description: The API routes are off by default. The host application turns them on and names the middleware that protects them, and the route file refuses a group without protection.
resource: src/Http/RouteProtection.php
tags: [security, authorization, middleware, api]
timestamp: 2026-12-23T18:00:00Z
---

# Schema

The API gives full create, read, update and delete access to all three tables. Validation
logic is data in this package, so write access changes how the host application validates,
without a deployment. Write access to `v_rules` also selects which class the engine
instantiates: see [Rule Class Instantiation](/security/rule-class-instantiation.md).
Treat the routes as an administrative surface.

## The posture

1. **Off by default.** `ValidationServiceProvider` registers no routes until
   `validation-engine.routes.enabled` is true.
2. **The host application chooses the protection.** `validation-engine.routes.middleware`
   applies to every route. The package does not know the users of the application, so it
   does not choose for them.
3. **No protection, no routes.** `RouteProtection::assertProtected()` throws
   `LogicException` when the route group has no middleware, or only middleware that does
   not check who sends the request: `api`, `web`, `guest`, `throttle`, `auth.session` and
   Laravel's session, cookie, cache and binding middleware.

| Key                 | Default | Meaning                              |
| ------------------- | ------- | ------------------------------------ |
| `routes.enabled`    | `false` | Register the routes                  |
| `routes.prefix`     | `api`   | The URI prefix                       |
| `routes.middleware` | `[]`    | Required when the routes are enabled |

## Why the application stops

The alternative was to leave the routes out and write a log entry. That hides the
mistake: the API gives `404` and nobody knows why. An exception shows the reason at once,
in development or in the deployment. `config:cache` starts the application before it
writes the file, so a configuration without protection cannot be cached.

When the routes are cached, Laravel does not load the route file, and the check does not
run. The cached routes keep the middleware that they had: run `route:cache` after a
change of the setting.

No environment variable turns the routes on. The switch and the protection are in one
file, so that a change of the environment cannot stop a production application. An
application can add `env()` to its published file.

## What the check does not do

The check finds missing protection, not wrong protection. `['auth']` passes, and every
user who can sign in can then change the rules. Use an ability or a role as well.

The check reads the names in the route group, without the names that
`withoutMiddleware()` removes. Use the same name in both places: the check does not
compare an alias such as `auth` with its class. It does not look inside a group: `api` and `web` do not
count, and a group of the application counts. It does not know about global middleware. An application that puts its
authentication there must also name it in the route group.

Put your own middleware before `api` in the list. Laravel sorts `auth` and `can`, but
not a class that it does not know. After `api`, such a class runs when the `{rule}` is
already resolved, so a refused caller can see from `403` or `404` whether an ID exists.

## Applications that include the route file

An application can include `routes/api.php` in its own route group, as the guide for
version 2.x said. The check is in the route file, so it covers this too. The setting
`routes.enabled` has no effect on the include.

## Form requests do not authorize

The form requests have no `authorize()` method, so Laravel allows the request. Ten of the
16 endpoints, `DELETE` included, have no form request. A check in the form requests would
protect only some of the API, so the route middleware does it for all.

Subclassing the controllers does not protect the routes: `routes/api.php` uses the
controller classes of the package.

## Read access

`index` on all three controllers returns the whole table, with no filter and no pages.

# Examples

```php
// config/validation-engine.php
'routes' => [
    'enabled' => true,
    'prefix' => 'api',
    'middleware' => ['api', 'auth:sanctum', 'can:manage-validation'],
],
```

`manage-validation` is an example. Define it with `Gate::define()` or a policy in the host
application; until then, `can:` denies every request. A guest gets `401`, a user without
the ability gets `403`.

# Citations

- Verified 2026-12-23 against git HEAD — `src/Providers/ValidationServiceProvider.php` registers routes only when enabled
- Verified 2026-12-23 against git HEAD — `routes/api.php` calls `RouteProtection::assertProtected()` before it declares a route
- Verified 2026-12-23 against git HEAD — `config/validation-engine.php` defaults
- Verified 2026-12-23 against git HEAD — `tests/Feature/Http/RouteProtectionTest.php` tests every endpoint as a guest, without the ability and with it
- Verified 2026-12-23 in a Laravel 13 application — `config:cache` fails, and writes no file, when the routes are enabled without protection

---
type: Security Control
title: Route Protection
description: The API routes are off by default. The host application turns them on and names the middleware that protects them, and the route file refuses a group without protection.
resource: src/Http/RouteProtection.php
tags: [security, authorization, middleware, api]
timestamp: 2026-12-24T00:30:00Z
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
3. **No known protection, no routes.** `RouteProtection::assertProtected()` throws
   `LogicException` when Laravel would run no middleware that is known to refuse a request.
   Known are Laravel's `Authenticate` (`auth`), `AuthenticateWithBasicAuth` (`auth.basic`)
   and `Authorize` (`can`), and the classes in `routes.protecting_middleware` with their
   subclasses. A subclass of a Laravel class counts when it overrides `redirectTo()` only:
   another override can let a guest pass, so the application must name such a class.
4. **Each request is checked again.** The routes have `RouteProtection` as middleware. It
   makes the same check for the route of the request.

| Key                            | Default | Meaning                                                        |
| ------------------------------ | ------- | -------------------------------------------------------------- |
| `routes.enabled`               | `false` | Register the routes                                            |
| `routes.prefix`                | `api`   | The URI prefix                                                 |
| `routes.middleware`            | `[]`    | Required when the routes are enabled                           |
| `routes.protecting_middleware` | `[]`    | Own middleware classes that the check must count as protection |

## Which list the check reads

The check reads the list that the router runs: `Router::gatherRouteMiddleware()` replaces
aliases and groups with classes, adds the `can()` conditions of the group, and removes what
`withoutMiddleware()` excludes. The spelling
therefore makes no difference. A group counts when it contains a class that is known.

The package names what protects, not what does not protect. An application can add any class
to the `api` and `web` groups, for example to set the language. If an unknown class counted,
such an application could register open routes with `['api']` only. The cost is one line of
configuration for an application that uses its own class.

The HTTP kernel gives the router its aliases and groups. A console command such as
`route:cache` has no HTTP kernel, so the check creates it first.

## Why the application stops

The alternative was to leave the routes out and write a log entry. That hides the
mistake: the API gives `404` and nobody knows why. An exception shows the reason at once,
in development or in the deployment. `config:cache` starts the application before it
writes the file, so a configuration without protection cannot be cached while the routes are
not cached.

When the routes are cached, Laravel does not load the route file, and only the check for each
request runs. It covers a cached route whose middleware group lost its protection. The cached
routes keep the middleware names that they had: run `route:cache` after a change of the
setting. `route:cache` also starts the application first, so it stops without protection and
writes no file.

A cache from version 2.x does not contain the check for each request. An application that
upgrades clears it.

No environment variable turns the routes on. The switch and the protection are in one
file, so that a change of the environment cannot stop a production application. An
application can add `env()` to its published file.

## What the check does not do

The check finds missing protection, not wrong protection. `['auth']` passes, and every
user who can sign in can then change the rules. Use an ability or a role as well.

The check does not know about global middleware. An application that puts its authentication
there must also name it in the route group. It cannot look inside a closure, so a closure does
not count.

An alias or a group that `AppServiceProvider` defines is not known yet when the package
registers the routes, because Laravel starts the providers of packages first. The application
then does not start. Define it with `withMiddleware()` in `bootstrap/app.php`, or use class
names. A package that starts earlier and calls `prependMiddlewareToGroup()` has no effect in a
console command, because the group does not exist yet. When `api` gets its protection only in
that way, name the middleware in the setting too.

Laravel resolves `{rule}` and `{validator}` after `auth` and before `can`. A signed-in user
without the ability can therefore see from `403` or `404` whether an ID exists. A guest can
do so too when the list has `can` without `auth`, so use both. Put your own middleware class before `api` in the list, so that it runs before the ID
is resolved.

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
- Verified 2026-12-24 in a Laravel 13 application — `config:cache` and `route:cache` fail, and write no file, when the routes are enabled without protection
- Verified 2026-12-24 in a Laravel 13 application — a guest gets `401` without a cache, with a route cache and with both caches, for a class, an alias and a group

# HTTP API

All routes are declared in [`routes/api.php`](../../../routes/api.php).

**The routes are off by default.** The host application turns them on in
`config/validation-engine.php`, and names the prefix and the middleware there. The
endpoint concepts below assume the default prefix, `api`.

The route names start with `validation-engine.`, so that an own `rules` resource of the
application does not stop `route:cache`. An application that includes the route file chooses
its own name prefix.

The package contains no authentication and no authorization, and it refuses to
register the routes without middleware for it. The middleware can answer every
endpoint with `401` or `403`. See [Route Protection](/security/route-protection.md).

| Group                                           | Routes                                      |
| ----------------------------------------------- | ------------------------------------------- |
| [Rules](rules-endpoints.md)                     | `apiResource('rules')`                      |
| [Validators](validators-endpoints.md)           | `apiResource('validators')` plus `validate` |
| [Validator Rules](validator-rules-endpoints.md) | Explicit two-segment composite-key routes   |

Every controller returns `JsonResponse`. Controllers extend the package's own
`Http\Controllers\Controller`, which adds Laravel's `AuthorizesRequests` and
`ValidatesRequests` traits.

Request bodies are validated by form request classes in `src/Http/Requests`,
so a malformed body produces Laravel's standard `422` response before the
controller runs.

OpenAPI attributes are on the models, enums, form requests, and controllers. See
[Style Conventions](/style/conventions.md) for the attribute rules and
[the DevOps guide](../../devops/README.md) for the generator command.

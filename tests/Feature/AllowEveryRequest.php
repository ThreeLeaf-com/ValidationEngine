<?php

namespace Tests\Feature;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Middleware for tests of the API that are not about its protection. */
class AllowEveryRequest
{
    /**
     * Pass the request on.
     *
     * @param Request $request The request.
     * @param Closure $next    The next middleware.
     *
     * @return Response The response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}

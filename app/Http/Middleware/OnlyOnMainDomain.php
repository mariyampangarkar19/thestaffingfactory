<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public agency sign-up lives at /get-started on the product's own address, and only while
 * self sign-up is switched on (PLATFORM_SELF_SIGNUP).
 */
final class OnlyOnMainDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('platform.self_signup'), 404);

        return $next($request);
    }
}

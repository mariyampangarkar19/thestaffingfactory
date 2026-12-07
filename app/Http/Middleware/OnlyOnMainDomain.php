<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public agency sign-up lives on the product's own address ({base_domain} or www.{base_domain}),
 * never on an agency's address, and only while self sign-up is switched on (PLATFORM_SELF_SIGNUP).
 */
final class OnlyOnMainDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $base = strtolower((string) config('platform.base_domain'));
        $host = strtolower($request->getHost());

        abort_unless(config('platform.self_signup') && in_array($host, [$base, 'www.'.$base], true), 404);

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * App ini murni API — paksa semua request di bawah /api/* dianggap
 * "expects JSON" apapun header Accept yang dikirim client. Tanpa ini,
 * ValidationException/AuthenticationException dari FormRequest & Sanctum
 * jatuh ke perilaku default Laravel untuk request "browser" (redirect 302
 * atau crash RouteNotFoundException karena tidak ada route('login')).
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}

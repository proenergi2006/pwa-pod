<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengizinkan token Sanctum dikirim lewat query string (?token=...), khusus
 * untuk endpoint yang dibuka via browser eksternal (mis. GET /shipments/{id}/pod
 * lewat url_launcher) — link semacam itu tidak bisa membawa header
 * Authorization seperti request Dio biasa. Trade-off yang disengaja: token
 * jadi terlihat di URL/history browser, dapat diterima untuk dokumen internal
 * seperti ini. Tidak berlaku jika header Authorization sudah ada.
 */
class TokenFromQueryString
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->headers->has('Authorization') && $request->query('token')) {
            $request->headers->set('Authorization', 'Bearer '.$request->query('token'));
        }

        return $next($request);
    }
}

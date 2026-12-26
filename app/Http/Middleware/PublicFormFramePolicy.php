<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Izinkan halaman form publik di-embed dari landing page pada domain Almira
 * (subdomain *.almiratravel.co.id) tanpa mengubah kebijakan halaman internal.
 */
final class PublicFormFramePolicy
{
    public const FRAME_ANCESTORS = "'self' https://almiratravel.co.id https://*.almiratravel.co.id https://umrohalmiratravel.com https://*.umrohalmiratravel.com";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->remove('X-Frame-Options');
        $response->headers->set('Content-Security-Policy', 'frame-ancestors '.self::FRAME_ANCESTORS);

        return $response;
    }
}

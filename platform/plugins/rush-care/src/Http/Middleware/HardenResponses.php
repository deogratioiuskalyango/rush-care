<?php

namespace Botble\RushCare\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers the core doesn't set (ported from IRON). The core already sends nosniff,
 * X-Frame-Options and Referrer-Policy.
 *  - HSTS and Secure session cookies on HTTPS.
 *  - Permissions-Policy: camera (prescription photos) and location (delivery address, rider app)
 *    for this site only; microphone and USB off.
 *  - A CSP that can't break pages: no framing by other sites, no <base> hijacking, no plugins.
 *    It sets no script-src, so the counter's service worker and module scripts keep working.
 */
class HardenResponses
{
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->isSecure()) {
            config(['session.secure' => true]);
        }

        $response = $next($request);

        if (! $response instanceof Response) {
            return $response;
        }

        $headers = $response->headers;

        if ($request->isSecure() && ! $headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! $headers->has('Permissions-Policy')) {
            $headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), payment=(self), microphone=(), usb=(), interest-cohort=()');
        }

        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        }

        return $response;
    }
}

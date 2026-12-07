<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Standard browser-side protections on every response.
 *
 * (A strict Content-Security-Policy is deliberately not set: the pages use Alpine.js inline expressions,
 * which a strict policy would break. The headers below cover clickjacking, MIME sniffing, referrer leaks,
 * unused browser features, and keeping private pages out of shared caches.)
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            // Nobody else may put our pages in a frame (clickjacking).
            'X-Frame-Options' => 'SAMEORIGIN',
            // The browser must trust the declared content type.
            'X-Content-Type-Options' => 'nosniff',
            // Do not leak full URLs (which can contain ids) to other sites.
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // A gym site needs none of these browser features; the payment one is allowed only for Razorpay's checkout window.
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(self "https://checkout.razorpay.com" "https://api.razorpay.com"), usb=()',
            // "allow-popups": banks' 3-D Secure pages open in a popup that must be able to report back to Razorpay's window.
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
        ];

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        // Only over HTTPS: tell browsers to refuse plain http for this site for a year.
        if ($request->isSecure() && config('app.force_https')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Signed-in pages hold personal and health data: the browser must not keep copies, so the
        // Back button after signing out does not reveal them.
        if ($request->user()) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}

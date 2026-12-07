<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protective filter for a known weakness in Laravel 10's built-in `email` validation rule
 * (CVE-2026-48019): it accepts addresses containing line breaks, which could be abused to inject
 * extra email headers. Any email field containing a control character is blanked before validation
 * runs, so the normal "email is required / invalid" message appears and nothing unsafe gets through.
 *
 * Laravel 10 no longer receives upstream fixes; this keeps the risk closed for the fields we use.
 */
class RejectUnsafeEmailInput
{
    /** Request fields that hold an email address. */
    private const FIELDS = ['email'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::FIELDS as $field) {
            $value = $request->input($field);

            if (is_string($value) && preg_match('/[\x00-\x1F\x7F]/', $value)) {
                $request->merge([$field => '']);
            }
        }

        return $next($request);
    }
}

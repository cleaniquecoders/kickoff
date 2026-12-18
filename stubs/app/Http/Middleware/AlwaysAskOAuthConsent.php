<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Passport skips the consent page for an app the user already approved and redirects at once.
 * After a login form that redirect is blocked by the login page's CSP form-action, and a public
 * client's identity cannot be proven, so the person confirms every time (RFC 8252, 8.6).
 */
class AlwaysAskOAuthConsent
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->merge(['prompt' => 'consent']);

        return $next($request);
    }
}

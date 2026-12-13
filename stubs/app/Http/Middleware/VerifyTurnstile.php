<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Rules\Turnstile;
use App\Settings\TurnstileSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cloudflare Turnstile on public forms, when switched on (TurnstileSettings::active()).
 *
 * In `fortify.middleware` (after GuardRegistration) it checks log in, forgot password
 * and reset password; sign-up is checked inside GuardRegistration, after its honeypot.
 * As the `turnstile` route middleware it checks that route's non-GET requests.
 * Fails open like App\Rules\Turnstile when Cloudflare cannot be reached.
 */
class VerifyTurnstile
{
    /** Fortify's public POST routes this guards; `register.store` is GuardRegistration's. */
    public const ROUTES = ['login.store', 'password.email', 'password.update'];

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $guarded = $scope === 'fortify' ? $request->routeIs(...self::ROUTES) : true;

        if ($guarded && ! $request->isMethodSafe() && app(TurnstileSettings::class)->active()) {
            Validator::make($request->only(Turnstile::FIELD), [
                Turnstile::FIELD => ['required', 'string', new Turnstile($request->ip())],
            ], [
                Turnstile::FIELD.'.required' => __('Please complete the security check.'),
            ])->validate();
        }

        return $next($request);
    }
}

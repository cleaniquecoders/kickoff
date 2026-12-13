<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Rules\Turnstile;
use App\Settings\TurnstileSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bot guards for Fortify's public sign-up, which ships with no throttle.
 *
 * Opening /register starts a clock in the session. Posting it runs the
 * `register` rate limiter (AppServiceProvider), then rejects a filled
 * honeypot, a post with no clock or faster than a person can type, and a
 * bare "Test" name, then checks Cloudflare Turnstile when it is switched on
 * (TurnstileSettings::active()). Runs on every Fortify route (config/fortify.php),
 * so it survives route:cache; anything that is not registration passes straight through.
 */
class GuardRegistration
{
    public const STARTED_AT = 'register.started_at';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('register') && $request->isMethod('GET')) {
            $request->session()->put(self::STARTED_AT, now()->getTimestamp());

            return $next($request);
        }

        if (! $request->routeIs('register.store')) {
            return $next($request);
        }

        return app(ThrottleRequests::class)->handle($request, function (Request $request) use ($next) {
            $startedAt = (int) $request->session()->get(self::STARTED_AT);

            if (filled($request->input('website'))
                || $startedAt === 0
                || now()->getTimestamp() - $startedAt < (int) config('fortify.registration.min_fill_seconds')) {
                throw ValidationException::withMessages([
                    'email' => __('We could not create your account. Please reload the page and try again.'),
                ]);
            }

            Validator::make($request->only('name'), [
                'name' => ['nullable', 'not_regex:/^\s*test\s*$/i'],
            ], [
                'name.not_regex' => __('Please enter your real name.'),
            ])->validate();

            if (app(TurnstileSettings::class)->active()) {
                Validator::make($request->only(Turnstile::FIELD), [
                    Turnstile::FIELD => ['required', 'string', new Turnstile($request->ip())],
                ], [
                    Turnstile::FIELD.'.required' => __('Please complete the security check.'),
                ])->validate();
            }

            return $next($request);
        }, 'register');
    }
}

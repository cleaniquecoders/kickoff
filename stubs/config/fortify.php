<?php

use App\Http\Middleware\GuardRegistration;
use App\Http\Middleware\VerifyTurnstile;
use Laravel\Fortify\Features;

return [

    /*
    |--------------------------------------------------------------------------
    | Fortify Guard
    |--------------------------------------------------------------------------
    */

    'guard' => 'web',

    /*
    |--------------------------------------------------------------------------
    | Fortify Password Broker
    |--------------------------------------------------------------------------
    */

    'passwords' => 'users',

    /*
    |--------------------------------------------------------------------------
    | Username / Email
    |--------------------------------------------------------------------------
    */

    'username' => 'email',

    'email' => 'email',

    /*
    |--------------------------------------------------------------------------
    | Lowercase Usernames
    |--------------------------------------------------------------------------
    */

    'lowercase_usernames' => true,

    /*
    |--------------------------------------------------------------------------
    | Home Path
    |--------------------------------------------------------------------------
    */

    'home' => '/dashboard',

    /*
    |--------------------------------------------------------------------------
    | Fortify Routes Prefix / Subdomain
    |--------------------------------------------------------------------------
    */

    'prefix' => '',

    'domain' => null,

    /*
    |--------------------------------------------------------------------------
    | Limiters
    |--------------------------------------------------------------------------
    */

    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
    ],

    /*
    |--------------------------------------------------------------------------
    | Views
    |--------------------------------------------------------------------------
    */

    'views' => true,

    /*
    |--------------------------------------------------------------------------
    | Fortify Route Middleware
    |--------------------------------------------------------------------------
    |
    | GuardRegistration throttles and bot-checks the public sign-up form.
    | VerifyTurnstile then checks Cloudflare Turnstile on log in, forgot password
    | and reset password when it is switched on. Every other route passes through.
    |
    */

    'middleware' => ['web', GuardRegistration::class, VerifyTurnstile::class.':fortify'],

    /*
    |--------------------------------------------------------------------------
    | Registration Bot Guards
    |--------------------------------------------------------------------------
    |
    | Limits for the public sign-up form (App\Http\Middleware\GuardRegistration)
    | and for verification emails (one per address per window, App\Models\User).
    | Scripted sign-ups rotate IPs and pace themselves under an hourly cap, so
    | the daily cap is the one that bites.
    |
    */

    'registration' => [
        'per_ip_per_hour' => (int) env('REGISTER_LIMIT_PER_IP', 5),
        'per_ip_per_day' => (int) env('REGISTER_LIMIT_PER_IP_DAILY', 10),
        'per_email_per_hour' => (int) env('REGISTER_LIMIT_PER_EMAIL', 3),
        'min_fill_seconds' => (int) env('REGISTER_MIN_FILL_SECONDS', 3),
        'verification_resend_minutes' => (int) env('VERIFICATION_RESEND_MINUTES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    */

    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::updateProfileInformation(),
        Features::updatePasswords(),
        // Passkeys (WebAuthn) — the Livewire starter kit ships the login/registration
        // views and the `passkeys` table migration + rate limiter. This feature flag is
        // what registers the `passkey.*` routes those views reference; without it the
        // login page throws RouteNotFoundException for [passkey.login-options].
        Features::passkeys(),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ],

];

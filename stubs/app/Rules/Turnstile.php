<?php

declare(strict_types=1);

namespace App\Rules;

use App\Settings\TurnstileSettings;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifies a Cloudflare Turnstile token with siteverify.
 *
 * Fails open: when Cloudflare cannot be reached (timeout, connection error or
 * 5xx) the request is allowed and a warning is logged; rate limits (and the
 * sign-up honeypot) still apply. A Cloudflare answer of "not valid" rejects.
 */
class Turnstile implements ValidationRule
{
    public const string FIELD = 'cf-turnstile-response';

    public const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(private readonly ?string $ip = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $response = Http::asForm()
                ->timeout((int) config('security.turnstile.timeout'))
                ->post(self::VERIFY_URL, [
                    'secret' => app(TurnstileSettings::class)->secretKey(),
                    'response' => (string) $value,
                    'remoteip' => $this->ip,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('Turnstile unreachable; request allowed (fail open).', ['error' => $e->getMessage()]);

            return;
        }

        if ($response->serverError()) {
            Log::warning('Turnstile returned a server error; request allowed (fail open).', ['status' => $response->status()]);

            return;
        }

        if ($response->json('success') !== true) {
            $codes = (array) $response->json('error-codes', []);

            if (array_intersect($codes, ['missing-input-secret', 'invalid-input-secret'])) {
                Log::error('Turnstile secret key is missing or wrong; every protected form is being rejected.', ['error-codes' => $codes]);
            }

            $fail(__('The security check failed. Please try again.'));
        }
    }
}

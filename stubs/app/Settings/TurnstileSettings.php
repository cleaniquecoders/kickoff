<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Cloudflare Turnstile on the public auth forms (sign-up, log in, forgot and reset password) (Admin > Settings > Bot protection).
 *
 * A null field is "not set here" and falls back to the TURNSTILE_* env var
 * (config/security.php). The secret is encrypted at rest and never rendered.
 *
 * @property bool|null $enabled
 * @property string|null $site_key
 * @property string|null $secret_key
 */
class TurnstileSettings extends Settings
{
    public ?bool $enabled;

    public ?string $site_key;

    public ?string $secret_key;

    public static function group(): string
    {
        return 'turnstile';
    }

    /**
     * @return array<int, string>
     */
    public static function encrypted(): array
    {
        return ['secret_key'];
    }

    public function siteKey(): ?string
    {
        return $this->site_key ?: (config('security.turnstile.site_key') ?: null);
    }

    public function secretKey(): ?string
    {
        return $this->secret_key ?: (config('security.turnstile.secret_key') ?: null);
    }

    /** Off until switched on and both keys are set; when off, the forms behave as before. */
    public function active(): bool
    {
        return (bool) ($this->enabled ?? config('security.turnstile.enabled'))
            && filled($this->siteKey())
            && filled($this->secretKey());
    }
}

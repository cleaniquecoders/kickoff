<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Settings;

use App\Settings\TurnstileSettings;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Admin > Settings > Bot protection (Cloudflare Turnstile on the public auth forms).
 *
 * The secret key is write-only: the stored value is never put on a public
 * property, so it never reaches the browser. A blank secret keeps the saved one.
 */
#[Layout('components.layouts.app')]
class Turnstile extends Component
{
    public bool $enabled = false;

    public string $siteKey = '';

    /** A NEW secret only. Never filled with the stored one. */
    public string $secretKey = '';

    public function mount(): void
    {
        $this->authorize('manage.settings');

        $settings = app(TurnstileSettings::class);
        $this->enabled = (bool) ($settings->enabled ?? config('security.turnstile.enabled'));
        $this->siteKey = (string) $settings->site_key;
    }

    public function save(): void
    {
        $this->authorize('manage.settings');

        $settings = app(TurnstileSettings::class);

        $this->validate([
            'enabled' => ['boolean'],
            'siteKey' => [$this->enabled && blank(config('security.turnstile.site_key')) ? 'required' : 'nullable', 'string', 'max:255'],
            'secretKey' => [$this->enabled && blank($settings->secretKey()) ? 'required' : 'nullable', 'string', 'max:255'],
        ], [], [
            'siteKey' => 'site key',
            'secretKey' => 'secret key',
        ]);

        $settings->enabled = $this->enabled;
        $settings->site_key = trim($this->siteKey) ?: null;

        if (trim($this->secretKey) !== '') {
            $settings->secret_key = trim($this->secretKey);
        }

        $settings->save();
        $this->secretKey = '';

        $this->dispatch('toast', type: 'success', message: __('Bot protection settings saved.'), duration: 3000);
    }

    public function render(): View
    {
        $settings = app(TurnstileSettings::class);

        return view('livewire.admin.settings.turnstile', [
            'secretSet' => filled($settings->secretKey()),
            'active' => $settings->active(),
        ]);
    }
}

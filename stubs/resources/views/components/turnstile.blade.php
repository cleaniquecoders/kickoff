{{-- Cloudflare Turnstile. Renders nothing unless enabled with both keys set (TurnstileSettings::active()). --}}
@php($turnstile = app(\App\Settings\TurnstileSettings::class))
@if ($turnstile->active())
    <div>
        <div class="cf-turnstile" data-sitekey="{{ $turnstile->siteKey() }}" data-theme="auto" data-size="flexible"></div>
        <flux:error :name="\App\Rules\Turnstile::FIELD" />
    </div>
    <script>
        // Load once; after a wire:navigate visit the script is already there, so render explicitly.
        (() => {
            if (window.turnstile) {
                document.querySelectorAll('.cf-turnstile:empty').forEach((el) => window.turnstile.render(el, { sitekey: el.dataset.sitekey, theme: 'auto', size: 'flexible' }));
                return;
            }
            const s = document.createElement('script');
            s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
            s.async = true;
            document.head.appendChild(s);
        })();
    </script>
@endif

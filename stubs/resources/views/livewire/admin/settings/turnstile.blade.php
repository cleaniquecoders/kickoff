<div>
    {{-- Full-page Livewire component: pin the route so the trail survives wire updates. --}}
    <x-breadcrumbs class="mb-6" for="admin.settings.turnstile" />

    <div class="flex items-end justify-between">
        <div>
            <flux:heading size="xl" level="1">{{ __('Bot protection') }}</flux:heading>
            <flux:text class="mt-2">{{ __('Cloudflare Turnstile on sign-up, log in, forgot password and reset password, to stop scripted attacks.') }}</flux:text>
        </div>
    </div>

    <flux:separator variant="subtle" class="my-6" />

    <form wire:submit="save" class="max-w-2xl">
        <x-card>
            <x-card.header>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center">
                        <x-lucide-shield-check class="h-6 w-6 text-brand-500 me-3" />
                        <flux:heading size="lg">{{ __('Cloudflare Turnstile') }}</flux:heading>
                    </div>
                    @if ($active)
                        <flux:badge color="green">{{ __('Protecting sign-in forms') }}</flux:badge>
                    @else
                        <flux:badge color="zinc">{{ __('Off') }}</flux:badge>
                    @endif
                </div>
            </x-card.header>
            <x-card.body class="space-y-6">
                <flux:field variant="inline">
                    <flux:switch wire:model="enabled" />
                    <flux:label>{{ __('Require Turnstile on the sign-in forms') }}</flux:label>
                </flux:field>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('Turnstile only runs when this is on and both keys are set. If Cloudflare cannot be reached, the form is allowed and a warning is logged; rate limits and the sign-up honeypot still apply.') }}
                </p>

                <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 text-xs text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                    {{ __('Need keys? In the Cloudflare dashboard open') }}
                    <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener noreferrer" class="font-medium text-brand-500 hover:underline">Turnstile</a>,
                    {{ __('add a widget for this site\'s hostname (Managed mode), then copy its site key and secret key here.') }}
                </div>

                <div>
                    <flux:input wire:model="siteKey" :label="__('Site key')" placeholder="0x4AAAAAAA..." autocomplete="off" />
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Public; rendered on the sign-in forms. Leave blank to use TURNSTILE_SITE_KEY.') }}
                    </p>
                </div>

                <flux:field>
                    <div class="flex items-center justify-between gap-2">
                        <flux:label>{{ __('Secret key') }}</flux:label>
                        @if ($secretSet)
                            <flux:badge size="sm" color="green">{{ __('Set') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="zinc">{{ __('Not set') }}</flux:badge>
                        @endif
                    </div>
                    <flux:input wire:model="secretKey" type="password" autocomplete="new-password"
                        :placeholder="$secretSet ? __('Leave blank to keep the current secret') : __('Paste the secret key')" />
                    <flux:description>{{ __('Stored encrypted and never shown again. Blank keeps the current one.') }}</flux:description>
                    <flux:error name="secretKey" />
                </flux:field>
            </x-card.body>
            <x-card.footer>
                <flux:button type="submit" variant="primary" icon="check" class="cursor-pointer">
                    {{ __('Save changes') }}
                </flux:button>
            </x-card.footer>
        </x-card>
    </form>
</div>

@php
    /**
     * OAuth consent page for AI apps. Passport passes $client, $user, $scopes, $request and $authToken.
     *
     * Passport uses up the session's auth token on the first submit, so a second click would fail:
     * both buttons lock once either form is sent.
     */
    $lock = "this.closest('[data-consent]').querySelectorAll('button').forEach(b => b.disabled = true)";
    $returnsTo = parse_url((string) $request->query('redirect_uri'), PHP_URL_HOST);
@endphp

<x-layouts::auth :title="__('Authorize :app', ['app' => $client->name])">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Authorize :app', ['app' => $client->name])"
            :description="__(':app wants to use :product as you, with your permissions.', ['app' => $client->name, 'product' => config('app.name')])"
        />

        <dl class="space-y-3 rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700">
            <div class="flex justify-between gap-4">
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Signed in as') }}</dt>
                <dd class="truncate font-medium text-zinc-900 dark:text-zinc-100">{{ $user->email }}</dd>
            </div>
            <div class="flex justify-between gap-4">
                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Returns to') }}</dt>
                <dd class="truncate font-medium text-zinc-900 dark:text-zinc-100">{{ $returnsTo }}</dd>
            </div>
        </dl>

        <flux:text class="text-sm">
            {{ __('Continue only if you started this from an app you trust. You can disconnect it at any time under Settings, MCP Tokens.') }}
        </flux:text>

        <div data-consent class="flex flex-col gap-3 sm:flex-row-reverse">
            <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1" onsubmit="{{ $lock }}">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <flux:button type="submit" variant="primary" class="w-full cursor-pointer">{{ __('Authorize') }}</flux:button>
            </form>

            <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1" onsubmit="{{ $lock }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <flux:button type="submit" class="w-full cursor-pointer">{{ __('Cancel') }}</flux:button>
            </form>
        </div>
    </div>
</x-layouts::auth>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data="{ darkMode: document.documentElement.classList.contains('dark') }" @dark-mode-changed.window="darkMode = $event.detail.darkMode">

<head>
    @include('partials.head')
</head>

@auth

    <body class="min-h-screen bg-white dark:bg-zinc-800">
        @include('partials.analytics-noscript')
        @php
            // Every signed-in user gets the rail + panel (NavRail, components/nav/rail.blade.php).
            $nav = \App\Actions\Builder\Menu\NavRail::resolve();
        @endphp

        <x-nav.rail :nav="$nav" />

        <!-- Mobile Header -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:button x-data variant="ghost" size="sm" icon="search" x-on:click="$dispatch('nav-palette-open')" :aria-label="__('Search pages')" />

            {{-- Mobile User Menu --}}
            <flux:dropdown position="top" align="end">
                <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />

                <x-user-menu />
            </flux:dropdown>
        </flux:header>

        <x-impersonating />

        {{ $slot }}

        <x-nav.palette :pages="$nav['pages']" />

        {{-- Toast Notifications --}}
        <x-toast />

        {{-- Convert session messages to toast --}}
        @if (session()->has('message'))
            <script>
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: {
                        type: 'success',
                        message: @js(session('message'))
                    }
                }));
            </script>
        @endif

        @if (session()->has('error'))
            <script>
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: {
                        type: 'error',
                        message: @js(session('error'))
                    }
                }));
            </script>
        @endif

        @fluxScripts

        {{-- Native, SDK-free g8desk support widget (renders only when enabled + configured). --}}
        <x-g8desk-support-widget />
    </body>
@else

    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <div class="flex items-center justify-center min-h-screen">
            <div class="text-center">
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white mb-4">{{ __('Authentication Required') }}</h1>
                <p class="text-gray-600 dark:text-gray-400 mb-6">{{ __('Please log in to access this area.') }}</p>
                <a href="{{ route('login') }}"
                    class="inline-flex items-center px-4 py-2 bg-blue-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-blue-700 active:bg-blue-900 focus:outline-none focus:border-blue-900 focus:ring ring-blue-300 disabled:opacity-25 transition ease-in-out duration-150">
                    {{ __('Log In') }}
                </a>
            </div>
        </div>

        {{-- Toast Notifications --}}
        <x-toast />

        {{-- Convert session messages to toast --}}
        @if (session()->has('message'))
            <script>
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: {
                        type: 'success',
                        message: @js(session('message'))
                    }
                }));
            </script>
        @endif

        @if (session()->has('error'))
            <script>
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: {
                        type: 'error',
                        message: @js(session('error'))
                    }
                }));
            </script>
        @endif

        @fluxScripts
    </body>
@endauth

</html>

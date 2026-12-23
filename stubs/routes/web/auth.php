<?php

use App\Livewire\Settings\McpTokens;
use App\Livewire\Settings\Security;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

// Settings routes for authenticated users (no email verification required for profile)
Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'settings.profile')
        ->name('settings.profile.edit');
});

// Settings routes for verified users only
Route::middleware(['auth', 'verified', 'throttle:60,1'])->group(function () {
    Route::livewire('settings/password', 'settings.password')
        ->name('settings.user-password.edit');

    Route::livewire('settings/appearance', 'settings.appearance')
        ->name('settings.appearance.edit');

    Route::livewire('settings/two-factor', 'settings.two-factor')
        ->middleware(
            when(
                Features::canManageTwoFactorAuthentication()
                    && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword'),
                ['password.confirm'],
                [],
            ),
        )
        ->name('settings.two-factor.show');

    // Password, two-factor and passkeys on one page. The starter kit's routes/settings.php is never loaded.
    Route::livewire('settings/security', Security::class)
        ->middleware('password.confirm')
        ->name('security.edit');

    Route::livewire('settings/mcp-tokens', McpTokens::class)
        ->name('settings.mcp-tokens.show');
});

// Password managers look here to find the passkey page.
Route::get('.well-known/passkey-endpoints', fn () => response()->json([
    'enroll' => route('security.edit'),
    'manage' => route('security.edit'),
]))->name('well-known.passkeys');

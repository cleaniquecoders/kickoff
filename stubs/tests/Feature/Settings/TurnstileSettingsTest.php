<?php

use App\Livewire\Admin\Settings\Turnstile;
use App\Models\User;
use App\Settings\TurnstileSettings;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

const TURNSTILE_ADMIN_SECRET = '1x0000000000000000000000000000000AA';

function turnstileAdmin(string $role = 'superadmin'): User
{
    test()->seed(AccessControlSeeder::class);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

describe('access', function () {
    it('redirects guests to login', function () {
        $this->get(route('admin.settings.turnstile'))->assertRedirect(route('login'));
    });

    it('forbids users without the settings permission', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.settings.turnstile'))
            ->assertForbidden();
    });

    it('forbids the save action for users without the settings permission', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test(Turnstile::class)->assertForbidden();
    });

    it('lets administrators and superadmins in', function (string $role) {
        $this->actingAs(turnstileAdmin($role))
            ->get(route('admin.settings.turnstile'))
            ->assertOk()
            ->assertSee('Cloudflare Turnstile');
    })->with(['administrator', 'superadmin']);

    it('is linked from the settings hub', function () {
        $this->actingAs(turnstileAdmin())
            ->get(route('admin.settings.index'))
            ->assertSee(route('admin.settings.turnstile'));
    });
});

it('saves the toggle and keys, encrypting the secret', function () {
    $this->actingAs(turnstileAdmin());

    Livewire::test(Turnstile::class)
        ->set('enabled', true)
        ->set('siteKey', '1x00000000000000000000AA')
        ->set('secretKey', TURNSTILE_ADMIN_SECRET)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('secretKey', '')
        ->assertDispatched('toast');

    $settings = app(TurnstileSettings::class);
    expect($settings->enabled)->toBeTrue()
        ->and($settings->site_key)->toBe('1x00000000000000000000AA')
        ->and($settings->secret_key)->toBe(TURNSTILE_ADMIN_SECRET)
        ->and($settings->active())->toBeTrue();

    $raw = DB::table('settings')->where('group', 'turnstile')->where('name', 'secret_key')->value('payload');
    expect($raw)->not->toContain(TURNSTILE_ADMIN_SECRET);
});

it('never echoes the stored secret, only set / not set', function () {
    $settings = app(TurnstileSettings::class);
    $settings->enabled = true;
    $settings->site_key = '1x00000000000000000000AA';
    $settings->secret_key = TURNSTILE_ADMIN_SECRET;
    $settings->save();

    $this->actingAs(turnstileAdmin())
        ->get(route('admin.settings.turnstile'))
        ->assertOk()
        ->assertSee('Set')
        ->assertDontSee(TURNSTILE_ADMIN_SECRET);

    Livewire::test(Turnstile::class)->assertSet('secretKey', '');
});

it('keeps the stored secret when saved blank', function () {
    $settings = app(TurnstileSettings::class);
    $settings->secret_key = TURNSTILE_ADMIN_SECRET;
    $settings->save();

    $this->actingAs(turnstileAdmin());

    Livewire::test(Turnstile::class)
        ->set('enabled', true)
        ->set('siteKey', '1x00000000000000000000AA')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(TurnstileSettings::class)->secret_key)->toBe(TURNSTILE_ADMIN_SECRET);
});

it('requires both keys to switch it on', function () {
    $this->actingAs(turnstileAdmin());

    Livewire::test(Turnstile::class)
        ->set('enabled', true)
        ->call('save')
        ->assertHasErrors(['siteKey' => 'required', 'secretKey' => 'required']);
});

it('can be switched off without keys', function () {
    $this->actingAs(turnstileAdmin());

    Livewire::test(Turnstile::class)->set('enabled', false)->call('save')->assertHasNoErrors();

    expect(app(TurnstileSettings::class)->active())->toBeFalse();
});

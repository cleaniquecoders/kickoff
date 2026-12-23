<?php

use App\Livewire\Settings\Security;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('password settings page can be rendered', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('settings.user-password.edit'))
        ->assertOk();
});

test('the security page asks for the password, then shows two-factor and passkeys', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/settings/security')->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get('/settings/security')
        ->assertOk()
        ->assertSee('Two-factor authentication')
        ->assertSee('No passkeys yet');
});

test('settings pages link to the security page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.profile.edit'))
        ->assertSee(route('security.edit'));
});

test('password managers can find the passkey page', function () {
    $this->getJson('/.well-known/passkey-endpoints')
        ->assertOk()
        ->assertJson(['enroll' => route('security.edit')]);
});

test('password can be updated', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user);

    $response = Livewire::test(Security::class)
        ->set('current_password', 'password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasNoErrors();

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user);

    $response = Livewire::test(Security::class)
        ->set('current_password', 'wrong-password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('updatePassword');

    $response->assertHasErrors(['current_password']);
});

<?php

use App\Http\Middleware\GuardRegistration;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

/** A session that opened the sign-up page a minute ago, as a person would. */
function startedRegistration(): array
{
    return [GuardRegistration::STARTED_AT => now()->subMinute()->timestamp];
}

function signup(array $overrides = []): array
{
    return array_merge([
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ], $overrides);
}

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->withSession(startedRegistration())->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('self-registered users get the default role', function () {
    $this->seed(AccessControlSeeder::class);

    $this->withSession(startedRegistration())->post(route('register.store'), [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    expect(User::where('email', 'jane@example.com')->first()->hasRole(config('access-control.default_role')))->toBeTrue();
});

test('the sign-up page renders the honeypot and starts the fill clock', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('name="website"', false)
        ->assertSessionHas(GuardRegistration::STARTED_AT);
});

test('a filled honeypot is rejected', function () {
    $this->withSession(startedRegistration())
        ->post(route('register.store'), signup(['website' => 'https://spam.example']))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
});

test('a post without opening the sign-up page is rejected', function () {
    $this->post(route('register.store'), signup())->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a form submitted faster than a person can fill it is rejected', function () {
    $this->get(route('register'));

    $this->post(route('register.store'), signup())->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('sign-ups named Test are rejected', function (string $name) {
    $this->withSession(startedRegistration())
        ->post(route('register.store'), signup(['name' => $name]))
        ->assertSessionHasErrors('name');

    $this->assertGuest();
})->with(['Test', ' test ', 'TEST']);

test('registration is rate limited per IP', function () {
    config(['fortify.registration.per_ip_per_hour' => 2]);

    foreach (range(1, 2) as $i) {
        $this->withSession(startedRegistration())
            ->post(route('register.store'), signup(['email' => "bot{$i}@example.com", 'website' => 'x']))
            ->assertStatus(302);
    }

    $this->withSession(startedRegistration())
        ->post(route('register.store'), signup(['email' => 'bot3@example.com']))
        ->assertStatus(429);
});

test('registration is rate limited per IP per day', function () {
    config(['fortify.registration.per_ip_per_day' => 1]);

    $this->withSession(startedRegistration())
        ->post(route('register.store'), signup(['email' => 'bot1@example.com', 'website' => 'x']))
        ->assertStatus(302);

    $this->travel(2)->hours();

    $this->withSession(startedRegistration())
        ->post(route('register.store'), signup(['email' => 'bot2@example.com']))
        ->assertStatus(429);
});

test('registration is rate limited per email address', function () {
    config(['fortify.registration.per_email_per_hour' => 1]);

    $this->withSession(startedRegistration())
        ->post(route('register.store'), signup(['website' => 'x']))
        ->assertStatus(302);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->withSession(startedRegistration())
        ->post(route('register.store'), signup())
        ->assertStatus(429);
});

test('a sign-up sends one verification email', function () {
    Notification::fake();

    $this->withSession(startedRegistration())->post(route('register.store'), signup())->assertSessionHasNoErrors();

    Notification::assertSentToTimes(User::where('email', 'test@example.com')->firstOrFail(), VerifyEmail::class, 1);
});

test('verification emails to one address are limited to one per window', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $user->sendEmailVerificationNotification();
    $user->sendEmailVerificationNotification();
    Notification::assertSentToTimes($user, VerifyEmail::class, 1);

    $this->travel((int) config('fortify.registration.verification_resend_minutes') + 1)->minutes();
    $user->sendEmailVerificationNotification();
    Notification::assertSentToTimes($user, VerifyEmail::class, 2);
});

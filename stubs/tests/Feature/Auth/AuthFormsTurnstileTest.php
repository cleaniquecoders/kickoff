<?php

use App\Http\Middleware\GuardRegistration;
use App\Models\User;
use App\Rules\Turnstile;
use App\Settings\TurnstileSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

// Log in, forgot password and reset password: App\Http\Middleware\VerifyTurnstile.
// Sign-up is covered by RegistrationTurnstileTest. Cloudflare's documented test keys only.

beforeEach(function () {
    $this->siteKey = '1x00000000000000000000AA';
    $this->secret = '1x0000000000000000000000000000000AA';
    $this->enable = function (): void {
        $settings = app(TurnstileSettings::class);
        $settings->enabled = true;
        $settings->site_key = $this->siteKey;
        $settings->secret_key = $this->secret;
        $settings->save();
    };

    $this->user = User::factory()->create(['email' => 'jane@example.com']);
    Notification::fake();
    Http::preventStrayRequests();
});

dataset('forms', [
    'log in' => [
        fn () => route('login'),
        fn () => route('login.store'),
        fn () => ['email' => 'jane@example.com', 'password' => 'password'],
    ],
    'forgot password' => [
        fn () => route('password.request'),
        fn () => route('password.email'),
        fn () => ['email' => 'jane@example.com'],
    ],
    'reset password' => [
        fn () => route('password.reset', ['token' => 'reset-token']),
        fn () => route('password.update'),
        fn () => [
            'token' => Password::createToken(User::firstWhere('email', 'jane@example.com')),
            'email' => 'jane@example.com',
            'password' => 'new-Password-123',
            'password_confirmation' => 'new-Password-123',
        ],
    ],
]);

it('is off by default: no widget and no call to Cloudflare', function (string $page, string $action, array $data) {
    $this->get($page)->assertOk()->assertDontSee('cf-turnstile', false);

    $this->post($action, $data)->assertSessionHasNoErrors();

    Http::assertNothingSent();
})->with('forms');

it('renders the widget with the site key but never the secret', function (string $page, string $action, array $data) {
    ($this->enable)();

    $this->get($page)
        ->assertOk()
        ->assertSee('class="cf-turnstile"', false)
        ->assertSee('data-sitekey="'.$this->siteKey.'"', false)
        ->assertDontSee($this->secret);
})->with('forms');

it('rejects a missing token without calling Cloudflare', function (string $page, string $action, array $data) {
    ($this->enable)();
    Http::fake();

    $this->post($action, $data)->assertSessionHasErrors(Turnstile::FIELD);

    $this->assertGuest();
    Http::assertNothingSent();
    Notification::assertNothingSent();
})->with('forms');

it('rejects a token Cloudflare says is not valid', function (string $page, string $action, array $data) {
    ($this->enable)();
    Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    $this->post($action, $data + [Turnstile::FIELD => 'bad-token'])->assertSessionHasErrors(Turnstile::FIELD);

    $this->assertGuest();
    Notification::assertNothingSent();
})->with('forms');

it('fails open when Cloudflare cannot be reached', function (string $page, string $action, array $data) {
    ($this->enable)();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

    $this->post($action, $data + [Turnstile::FIELD => 'any-token'])->assertSessionHasNoErrors();
})->with('forms');

it('lets a valid token through: log in, reset link sent, password reset', function () {
    ($this->enable)();
    Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => true])]);

    $this->post(route('password.email'), ['email' => 'jane@example.com', Turnstile::FIELD => 'good-token'])->assertSessionHasNoErrors();
    Notification::assertSentTo($this->user, ResetPassword::class);

    $this->post(route('login.store'), ['email' => 'jane@example.com', 'password' => 'password', Turnstile::FIELD => 'good-token'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($this->user);
    Http::assertSentCount(2);
});

it('guards an app route that uses the turnstile middleware, on non-GET only', function () {
    Route::middleware(['web', 'turnstile'])->match(['get', 'post'], '/_test/turnstile-form', fn () => 'ok');
    ($this->enable)();
    Http::fake([Turnstile::VERIFY_URL => fn (HttpRequest $request) => Http::response(['success' => $request['response'] === 'good-token'])]);

    $this->get('/_test/turnstile-form')->assertOk();
    $this->post('/_test/turnstile-form')->assertSessionHasErrors(Turnstile::FIELD);
    $this->post('/_test/turnstile-form', [Turnstile::FIELD => 'bad-token'])->assertSessionHasErrors(Turnstile::FIELD);
    $this->post('/_test/turnstile-form', [Turnstile::FIELD => 'good-token'])->assertOk()->assertSee('ok');
});

it('passes an app route straight through while Turnstile is off', function () {
    Route::middleware(['web', 'turnstile'])->post('/_test/turnstile-form', fn () => 'ok');

    $this->post('/_test/turnstile-form')->assertOk();
    Http::assertNothingSent();
});

it('does not check sign-up twice', function () {
    $this->skipUnlessFortifyHas(Features::registration());
    ($this->enable)();
    Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => true])]);

    $this->withSession([GuardRegistration::STARTED_AT => now()->subMinute()->timestamp])
        ->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            Turnstile::FIELD => 'good-token',
        ])->assertSessionHasNoErrors();

    Http::assertSentCount(1);
});

<?php

use App\Http\Middleware\GuardRegistration;
use App\Models\User;
use App\Rules\Turnstile;
use App\Settings\TurnstileSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Features;

// Cloudflare's documented test keys: never real keys.
const TURNSTILE_TEST_SITE_KEY = '1x00000000000000000000AA';
const TURNSTILE_TEST_SECRET = '1x0000000000000000000000000000000AA';

function enableTurnstile(): void
{
    $settings = app(TurnstileSettings::class);
    $settings->enabled = true;
    $settings->site_key = TURNSTILE_TEST_SITE_KEY;
    $settings->secret_key = TURNSTILE_TEST_SECRET;
    $settings->save();
}

function turnstileSignup(array $overrides = []): array
{
    return array_merge([
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ], $overrides);
}

function postSignup(array $data)
{
    return test()->withSession([GuardRegistration::STARTED_AT => now()->subMinute()->timestamp])
        ->post(route('register.store'), $data);
}

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
    Http::preventStrayRequests();
});

it('is off by default: no widget and sign-up works without a token', function () {
    $this->get(route('register'))->assertOk()->assertDontSee('cf-turnstile', false);

    postSignup(turnstileSignup())->assertSessionHasNoErrors();

    $this->assertAuthenticated();
    Http::assertNothingSent();
});

it('stays off when enabled without both keys', function () {
    $settings = app(TurnstileSettings::class);
    $settings->enabled = true;
    $settings->site_key = TURNSTILE_TEST_SITE_KEY;
    $settings->save();

    expect($settings->active())->toBeFalse();
    postSignup(turnstileSignup())->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

it('falls back to env keys', function () {
    config([
        'security.turnstile.enabled' => true,
        'security.turnstile.site_key' => TURNSTILE_TEST_SITE_KEY,
        'security.turnstile.secret_key' => TURNSTILE_TEST_SECRET,
    ]);

    expect(app(TurnstileSettings::class)->active())->toBeTrue();
    $this->get(route('register'))->assertSee('data-sitekey="'.TURNSTILE_TEST_SITE_KEY.'"', false);
});

it('renders the widget with the site key but never the secret', function () {
    enableTurnstile();

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('class="cf-turnstile"', false)
        ->assertSee('data-sitekey="'.TURNSTILE_TEST_SITE_KEY.'"', false)
        ->assertSee('data-theme="auto"', false)
        ->assertDontSee(TURNSTILE_TEST_SECRET);
});

it('accepts a valid token and sends secret, token and remote ip', function () {
    enableTurnstile();
    Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => true])]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
    postSignup(turnstileSignup([Turnstile::FIELD => 'good-token']))->assertSessionHasNoErrors();

    $this->assertAuthenticated();
    Http::assertSent(fn (HttpRequest $request) => $request->url() === Turnstile::VERIFY_URL
        && $request['secret'] === TURNSTILE_TEST_SECRET
        && $request['response'] === 'good-token'
        && $request['remoteip'] === '203.0.113.9');
});

it('rejects an invalid token', function () {
    enableTurnstile();
    Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    postSignup(turnstileSignup([Turnstile::FIELD => 'bad-token']))->assertSessionHasErrors(Turnstile::FIELD);

    $this->assertGuest();
    expect(User::where('email', 'jane@example.com')->exists())->toBeFalse();
});

it('rejects a missing token without calling Cloudflare', function () {
    enableTurnstile();
    Http::fake();

    postSignup(turnstileSignup())->assertSessionHasErrors(Turnstile::FIELD);

    $this->assertGuest();
    Http::assertNothingSent();
});

it('fails open when Cloudflare times out, and logs a warning', function () {
    enableTurnstile();
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
    Log::spy();

    postSignup(turnstileSignup([Turnstile::FIELD => 'any-token']))->assertSessionHasNoErrors();

    $this->assertAuthenticated();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'Turnstile unreachable'))->once();
});

it('fails open on a Cloudflare 5xx, and logs a warning', function () {
    enableTurnstile();
    Http::fake([Turnstile::VERIFY_URL => Http::response('', 503)]);
    Log::spy();

    postSignup(turnstileSignup([Turnstile::FIELD => 'any-token']))->assertSessionHasNoErrors();

    $this->assertAuthenticated();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'server error'))->once();
});

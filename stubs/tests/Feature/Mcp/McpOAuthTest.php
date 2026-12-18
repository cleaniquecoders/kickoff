<?php

declare(strict_types=1);

use App\Actions\Mcp\RevokeOAuthAccess;
use App\Livewire\Settings\McpTokens;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Livewire\Livewire;

const CHATGPT_CALLBACK = 'https://chatgpt.com/connector/oauth/abc123';
const PKCE_VERIFIER = 'a-code-verifier-that-is-long-enough-for-pkce-0123456789';

function registerMcpClient(string $redirect = CHATGPT_CALLBACK): string
{
    return test()->postJson('/oauth/register', ['client_name' => 'Test AI', 'redirect_uris' => [$redirect]])
        ->assertCreated()
        ->json('client_id');
}

function consentUrl(string $clientId, string $redirect = CHATGPT_CALLBACK): string
{
    return '/oauth/authorize?'.http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirect,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'xyz',
        'resource' => route('mcp-kit.tasks'),
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', PKCE_VERIFIER, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]);
}

/** The whole sign-in, as an AI app does it. @return array<string, mixed> */
function signInMcpClient(User $user, string $clientId): array
{
    test()->actingAs($user)->get(consentUrl($clientId))->assertOk();

    $location = test()->post('/oauth/authorize', [
        'state' => 'xyz',
        'client_id' => $clientId,
        'auth_token' => session('authToken'),
    ])->assertRedirect()->headers->get('Location');

    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    $tokens = test()->post('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => CHATGPT_CALLBACK,
        'code' => $query['code'],
        'code_verifier' => PKCE_VERIFIER,
    ])->assertOk()->json();

    freshRequest();
    session()->flush();

    return $tokens;
}

/** Routes keep their controller between test requests, and Passport's keeps the first user's guard. */
function freshRequest(): void
{
    Auth::forgetGuards();

    foreach (Route::getRoutes() as $route) {
        $route->flushController();
    }
}

function callMcp(string $bearer)
{
    freshRequest();

    return test()->postJson(route('mcp-kit.tasks'), ['jsonrpc' => '2.0', 'method' => 'tools/list', 'id' => 1], [
        'Accept' => 'application/json, text/event-stream',
        'Authorization' => 'Bearer '.$bearer,
    ]);
}

it('publishes metadata strict clients accept', function () {
    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('code_challenge_methods_supported', ['S256'])
        ->assertJsonPath('registration_endpoint', url('/oauth/register'))
        ->assertJsonFragment(['token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post']]);

    $path = parse_url(route('mcp-kit.tasks'), PHP_URL_PATH);

    $this->getJson('/.well-known/oauth-protected-resource'.$path)
        ->assertOk()
        ->assertJsonPath('resource', route('mcp-kit.tasks'));
});

it('tells a client without a token where to sign in', function () {
    $header = $this->postJson(route('mcp-kit.tasks'))->assertUnauthorized()->headers->get('WWW-Authenticate');

    expect($header)->toContain('resource_metadata=');
});

it('registers AI apps with https or local redirects only', function (string $redirect, int $status) {
    $this->postJson('/oauth/register', ['client_name' => 'Test AI', 'redirect_uris' => [$redirect]])->assertStatus($status);
})->with([
    'Claude' => ['https://claude.ai/api/mcp/auth_callback', 201],
    'ChatGPT, fixed' => ['https://chatgpt.com/connector_platform_oauth_redirect', 201],
    'ChatGPT, per connection' => [CHATGPT_CALLBACK, 201],
    'Claude Code and Gemini CLI' => ['http://localhost:53682/callback', 201],
    'plain http elsewhere' => ['http://evil.example/callback', 400],
    'lookalike of localhost' => ['http://localhost.evil.example/callback', 400],
    'script' => ['javascript:alert(1)', 400],
]);

it('lets an app on this machine sign in on a new port, and nothing else', function (string $redirect, int $status) {
    $clientId = registerMcpClient('http://localhost:53682/callback');

    $this->actingAs(User::factory()->create())->get(consentUrl($clientId, $redirect))->assertStatus($status);
})->with([
    'new port' => ['http://localhost:61234/callback', 200],
    'other path' => ['http://localhost:61234/other', 401],
    'lookalike host' => ['http://localhost.evil.example:53682/callback', 401],
    'user info' => ['http://localhost:1@evil.example/callback', 401],
]);

it('limits how often apps may register', function () {
    foreach (range(1, 30) as $ignored) {
        registerMcpClient();
    }

    $this->postJson('/oauth/register', ['redirect_uris' => [CHATGPT_CALLBACK]])->assertTooManyRequests();
});

it('lets the consent page, and only that page, send the browser back to the app', function () {
    config(['security.headers.csp' => true]);

    $this->actingAs(User::factory()->create());
    $page = $this->get(consentUrl(registerMcpClient()))
        ->assertOk()
        ->assertSee('Authorize Test AI')
        ->assertSee('chatgpt.com')
        ->assertSee('disabled = true', false);

    expect($page->headers->get('Content-Security-Policy'))->toMatch("/form-action 'self' https:\/\/chatgpt\.com(;|$)/")
        ->and($this->get(route('dashboard'))->headers->get('Content-Security-Policy'))->not->toContain('chatgpt.com');
});

it('signs an app in and answers it, with Sanctum tokens still working', function () {
    $user = User::factory()->create();
    $sanctum = $user->createToken('cli')->plainTextToken;
    $tokens = signInMcpClient($user, registerMcpClient());

    callMcp($tokens['access_token'])->assertOk()->assertJsonStructure(['result' => ['tools']]);
    callMcp($sanctum)->assertOk();
    callMcp('wrong')->assertUnauthorized();
});

it('keeps an app signed in by refreshing, until it is disconnected', function () {
    $user = User::factory()->create();
    $clientId = registerMcpClient();
    $tokens = signInMcpClient($user, $clientId);
    $refresh = fn (string $token) => $this->post('/oauth/token', [
        'grant_type' => 'refresh_token',
        'client_id' => $clientId,
        'refresh_token' => $token,
    ]);

    $tokens = $refresh($tokens['refresh_token'])->assertOk()->json();
    callMcp($tokens['access_token'])->assertOk();

    app(RevokeOAuthAccess::class)->handle($user);
    $refresh($tokens['refresh_token'])->assertStatus(400);
});

it('asks for consent again for an app that was approved before', function () {
    $user = User::factory()->create();
    $clientId = registerMcpClient();
    signInMcpClient($user, $clientId);

    $this->actingAs($user)->get(consentUrl($clientId))->assertOk()->assertSee('Authorize Test AI');
});

it('explains a consent page that was sent twice', function () {
    $this->actingAs(User::factory()->create())
        ->post('/oauth/authorize', ['auth_token' => 'used'])
        ->assertStatus(419);
});

it('refuses a suspended user on both kinds of token', function () {
    $user = User::factory()->create();
    $sanctum = $user->createToken('cli')->plainTextToken;
    $tokens = signInMcpClient($user, registerMcpClient());
    $user->suspend();

    callMcp($tokens['access_token'])->assertForbidden();
    callMcp($sanctum)->assertForbidden();
});

it('lists connected apps and disconnects only the caller\'s', function () {
    Gate::define('mcp-kit.view-tasks', fn () => true);
    [$me, $other] = User::factory()->count(2)->create();
    $clientId = registerMcpClient();
    $mine = signInMcpClient($me, $clientId);
    $theirs = signInMcpClient($other, $clientId);

    Livewire::actingAs($me)->test(McpTokens::class)
        ->assertSee('Test AI')
        ->call('disconnect', $clientId)
        ->assertDontSee('Test AI');

    expect(Token::where('user_id', $me->id)->where('revoked', false)->exists())->toBeFalse()
        ->and(RefreshToken::where('revoked', false)->count())->toBe(1);

    callMcp($mine['access_token'])->assertUnauthorized();
    callMcp($theirs['access_token'])->assertOk();
});

it('gives a superadmin every kit ability over OAuth, and a user none', function () {
    $this->seed(AccessControlSeeder::class);
    $admin = User::factory()->create()->assignRole('superadmin');
    $user = User::factory()->create()->syncRoles('user');

    Passport::actingAs($admin);
    Auth::shouldUse('api');

    foreach (config('mcp-kit.abilities') as $ability) {
        expect($admin->can($ability))->toBeTrue("{$ability} denied to superadmin")
            ->and($user->can($ability))->toBeFalse("{$ability} allowed to user");
    }
});

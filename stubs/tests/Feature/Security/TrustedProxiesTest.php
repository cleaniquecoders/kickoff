<?php

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_test/client-ip', fn () => request()->ip());
});

/** Re-read config/trustedproxy.php with the given environment values. */
function trustedProxyConfig(array $env): array
{
    $backup = $_SERVER;
    foreach ($env as $key => $value) {
        $_SERVER[$key] = $value;
    }

    try {
        return require config_path('trustedproxy.php');
    } finally {
        $_SERVER = $backup;
    }
}

function useTrustedProxyConfig(array $env = []): void
{
    config(['trustedproxy' => trustedProxyConfig($env)]);
}

function clientIp(string $remoteAddr, array $headers): string
{
    return test()->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
        ->withHeaders($headers)
        ->get('/_test/client-ip')
        ->assertOk()
        ->getContent();
}

it('ignores X-Forwarded-For from an untrusted address', function () {
    useTrustedProxyConfig();

    expect(clientIp('203.0.113.9', ['X-Forwarded-For' => '198.51.100.7']))->toBe('203.0.113.9');
});

it('uses the forwarded client IP from a trusted private proxy', function () {
    useTrustedProxyConfig();

    expect(clientIp('172.18.0.1', ['X-Forwarded-For' => '198.51.100.7']))->toBe('198.51.100.7')
        ->and(clientIp('127.0.0.1', ['X-Forwarded-For' => '1.1.1.1, 198.51.100.7']))->toBe('198.51.100.7');
});

it('never honours a wildcard in TRUSTED_PROXIES', function () {
    useTrustedProxyConfig(['TRUSTED_PROXIES' => '*']);

    expect(config('trustedproxy.proxies'))->not->toContain('*')
        ->toContain('172.16.0.0/12')
        ->and(trustedProxyConfig(['TRUSTED_PROXIES' => '10.1.2.3,*'])['proxies'])->toBe(['10.1.2.3'])
        ->and(clientIp('203.0.113.9', ['X-Forwarded-For' => '198.51.100.7']))->toBe('203.0.113.9');
});

it('does not trust Cloudflare unless switched on', function () {
    useTrustedProxyConfig();

    expect(clientIp('104.16.0.10', [
        'X-Forwarded-For' => '198.51.100.7',
        'CF-Connecting-IP' => '198.51.100.7',
    ]))->toBe('104.16.0.10');
});

it('takes the client IP from a request that came through Cloudflare', function () {
    useTrustedProxyConfig(['TRUST_CLOUDFLARE' => 'true']);

    // Cloudflare straight to PHP.
    expect(clientIp('104.16.0.10', ['CF-Connecting-IP' => '198.51.100.7']))->toBe('198.51.100.7')
        // Cloudflare, then our own nginx, which appends the edge to X-Forwarded-For.
        ->and(clientIp('172.18.0.1', [
            'X-Forwarded-For' => '6.6.6.6, 198.51.100.7, 2606:4700::1',
            'CF-Connecting-IP' => '198.51.100.7',
        ]))->toBe('198.51.100.7')
        // A proxy that overwrote X-Forwarded-For with the edge alone.
        ->and(clientIp('127.0.0.1', [
            'X-Forwarded-For' => '172.64.0.5',
            'CF-Connecting-IP' => '198.51.100.7',
        ]))->toBe('198.51.100.7');
});

it('ignores Cloudflare headers from an address outside Cloudflare', function () {
    useTrustedProxyConfig(['TRUST_CLOUDFLARE' => 'true']);

    // Straight to the origin, bypassing Cloudflare.
    expect(clientIp('203.0.113.9', [
        'X-Forwarded-For' => '198.51.100.7',
        'CF-Connecting-IP' => '198.51.100.7',
    ]))->toBe('203.0.113.9')
        // Through our own nginx, still not from Cloudflare: the forged edge sits behind the real client.
        ->and(clientIp('172.18.0.1', [
            'X-Forwarded-For' => '104.16.0.10, 203.0.113.9',
            'CF-Connecting-IP' => '198.51.100.7',
        ]))->toBe('203.0.113.9');
});

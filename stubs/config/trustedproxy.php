<?php

/*
|--------------------------------------------------------------------------
| Cloudflare edge ranges
|--------------------------------------------------------------------------
|
| Cloudflare's published ranges, from https://www.cloudflare.com/ips-v4 and
| https://www.cloudflare.com/ips-v6 (listed at https://www.cloudflare.com/ips/),
| checked 13 Dec 2026. Static on purpose: nothing is fetched per request.
| Compare with those URLs now and then and update this list by hand.
|
*/

$cloudflare = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
    '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
    '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
    '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

$private = ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7'];

// "*", "**" and "REMOTE_ADDR" mean "trust whoever connects" and are dropped: with them any
// client picks its own IP through X-Forwarded-For and walks past per-IP limits and audit logs.
// A list left empty by that falls back to the private ranges, so nginx in front still works.
$proxies = array_values(array_filter(
    array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', implode(',', $private)))),
    fn (string $proxy): bool => ! in_array($proxy, ['', '*', '**', 'REMOTE_ADDR'], true),
)) ?: $private;

$trustCloudflare = (bool) env('TRUST_CLOUDFLARE', false);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | IPs / CIDR ranges whose X-Forwarded-* headers are honoured, from
    | TRUSTED_PROXIES (comma-separated). The default is loopback + private
    | ranges: nginx on the same box, Docker networks, a VPC load balancer and
    | local `bin/share` tunnels (they connect from 127.0.0.1). A wildcard is
    | never honoured; a list of only "*" means the default.
    |
    | TRUST_CLOUDFLARE=true adds Cloudflare's ranges, for a domain proxied by
    | Cloudflare (orange cloud). The client IP then comes from CF-Connecting-IP,
    | but only on a request that really arrived from a Cloudflare edge
    | (App\Http\Middleware\TrustCloudflareClientIp).
    |
    */

    'proxies' => $trustCloudflare ? [...$proxies, ...$cloudflare] : $proxies,

    'cloudflare' => $trustCloudflare,

    'cloudflare_ranges' => $cloudflare,

];

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * With TRUST_CLOUDFLARE on, the visitor is the CF-Connecting-IP header, but only when the
 * hop that reached our own trusted proxies is a Cloudflare edge. Anyone else sending the
 * header is ignored. X-Forwarded-For is rewritten to "<visitor>, <edge>, <our proxies>" so
 * request()->ip() and the framework's trusted-proxy rules give the same answer.
 */
class TrustCloudflareClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $visitor = $request->headers->get('CF-Connecting-IP');

        if (! config('trustedproxy.cloudflare') || ! filter_var($visitor, FILTER_VALIDATE_IP)) {
            return $next($request);
        }

        $forwarded = array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) $request->headers->get('X-Forwarded-For')),
        )));
        $hops = [...$forwarded, (string) $request->server->get('REMOTE_ADDR')];

        // Walk back from our side: step over our own proxies; the first other hop must be Cloudflare.
        for ($i = count($hops) - 1; $i >= 0; $i--) {
            if (IpUtils::checkIp($hops[$i], config('trustedproxy.cloudflare_ranges'))) {
                $request->headers->set('X-Forwarded-For', implode(', ', [$visitor, ...array_slice($forwarded, $i)]));

                break;
            }

            if (! IpUtils::checkIp($hops[$i], config('trustedproxy.proxies'))) {
                break;
            }
        }

        return $next($request);
    }
}

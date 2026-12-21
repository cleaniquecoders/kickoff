<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Contracts\HostResolver;
use App\Exceptions\ActionException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;

/**
 * Gets a file from a link an AI app gave us, without letting that link reach anything private (SSRF).
 *
 * Only listed hosts, only https on 443, only public addresses. The address that was checked is the one
 * connected to, so DNS cannot answer differently the second time. Every redirect is checked again.
 */
class FetchRemoteFile
{
    private const int MAX_REDIRECTS = 3;

    public function __construct(private readonly HostResolver $resolver, private readonly Factory $http) {}

    public function __invoke(string $url): string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = $this->get($url);

            if (! $response->redirect()) {
                return $this->content($response);
            }

            $next = $response->header('Location');
            $url = str_starts_with($next, '/') && ! str_starts_with($next, '//') ? 'https://'.parse_url($url, PHP_URL_HOST).$next : $next;
        }

        throw new ActionException(__('This link sends us on too many times.'));
    }

    private function get(string $url): Response
    {
        [$host, $address] = $this->check($url);
        $limit = (int) config('mcp-files.max_bytes');
        $tooBig = false;

        try {
            return $this->http
                ->timeout((int) config('mcp-files.timeout'))->connectTimeout(5)
                ->withoutRedirecting()
                ->withUserAgent((string) config('app.name'))
                ->withOptions([
                    'proxy' => '',
                    'protocols' => ['https'],
                    'decode_content' => false,
                    'curl' => [CURLOPT_RESOLVE => [$host.':443:'.(str_contains($address, ':') ? '['.$address.']' : $address)]],
                    // Stops a file that is bigger than it said, or never said.
                    'progress' => function (int $total, int $got) use ($limit, &$tooBig): void {
                        if ($tooBig = $total > $limit || $got > $limit) {
                            throw new ActionException('Too big.');
                        }
                    },
                ])
                ->get($url);
        } catch (ConnectionException|ActionException) {
            // Guzzle wraps what the progress callback throws, so the reason is kept in $tooBig.
            throw $tooBig
                ? new ActionException(__('This file is over the :limit MB limit.', ['limit' => intdiv($limit, 1048576)]))
                : new ActionException(__('We could not get the file from :host. Send it again.', ['host' => $host]));
        }
    }

    /** @return array{0: string, 1: string} the host, and the one address to connect to */
    private function check(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass']) || ($parts['port'] ?? 443) !== 443) {
            throw new ActionException(__('Only a plain https:// link can be used.'));
        }

        if (! $this->isListed($host)) {
            throw new ActionException(__('Files cannot be fetched from :host. Send a small file in `content` instead.', ['host' => $host]));
        }

        $addresses = $this->resolver->addresses($host);

        // One private address among public ones is enough to refuse.
        foreach ($addresses as $address) {
            if (! $this->isPublic($address)) {
                $addresses = [];
            }
        }

        return [$host, $addresses[0] ?? throw new ActionException(__('We could not reach :host.', ['host' => $host]))];
    }

    private function isListed(string $host): bool
    {
        foreach ((array) config('mcp-files.hosts') as $listed) {
            $listed = strtolower((string) $listed);
            $pattern = str_replace('\\*', '[a-z0-9]+', preg_quote($listed, '/'));

            if (str_starts_with($listed, '.') ? str_ends_with($host, $listed) : preg_match('/\A'.$pattern.'\z/', $host) === 1) {
                return true;
            }
        }

        return false;
    }

    private function isPublic(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        $packed = (string) inet_pton($address);

        // IPv6 forms that carry an IPv4 address inside (mapped, NAT64, 6to4), and multicast.
        return strlen($packed) === 4
            ? ord($packed[0]) < 224
            : ! str_starts_with($packed, str_repeat("\0", 10)) && ! str_starts_with($packed, "\x00\x64\xff\x9b") && ! str_starts_with($packed, "\x20\x02") && $packed[0] !== "\xff";
    }

    private function content(Response $response): string
    {
        if (! $response->successful()) {
            throw new ActionException(__('The link answered :status. It may have expired: send the file again.', ['status' => $response->status()]));
        }

        return $response->body();
    }
}

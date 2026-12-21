<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Contracts\HostResolver;

class DnsHostResolver implements HostResolver
{
    public function addresses(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $addresses = array_filter(array_map(fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null, $records));

        return array_values(array_unique($addresses));
    }
}

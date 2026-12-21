<?php

declare(strict_types=1);

namespace App\Contracts;

interface HostResolver
{
    /** @return list<string> every IPv4 and IPv6 address of the host */
    public function addresses(string $host): array;
}

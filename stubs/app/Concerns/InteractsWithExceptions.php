<?php

declare(strict_types=1);

namespace App\Concerns;

trait InteractsWithExceptions
{
    /**
     * Throw unless the condition holds. Alias of throwUnless().
     */
    public static function unless(bool $condition, ?string $method = null, ?string $message = null, mixed ...$args): void
    {
        self::throwUnless($condition, $method, $message, ...$args);
    }

    /**
     * Throw when the condition holds: `$method(...$args)` if this class has it, else `new self($message)`.
     */
    public static function throwIf(bool $condition, ?string $method = null, ?string $message = null, mixed ...$args): void
    {
        if (! $condition) {
            return;
        }

        if ($method && method_exists(self::class, $method)) {
            throw self::$method(...$args);
        }

        throw new self($message ?? '');
    }

    public static function throwUnless(bool $condition, ?string $method = null, ?string $message = null, mixed ...$args): void
    {
        self::throwIf(! $condition, $method, $message, ...$args);
    }
}

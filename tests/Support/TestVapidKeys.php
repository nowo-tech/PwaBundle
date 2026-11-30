<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Support;

use Minishlink\WebPush\VAPID;

/**
 * VAPID key pairs generated at runtime for tests (no key is ever committed).
 */
final class TestVapidKeys
{
    /** @var array<string, array{publicKey: string, privateKey: string}> */
    private static array $pairs = [];

    /**
     * A fresh P-256 pair, memoized per name for the test process.
     *
     * @return array{publicKey: string, privateKey: string}
     */
    public static function pair(string $name = 'default'): array
    {
        return self::$pairs[$name] ??= VAPID::createVapidKeys();
    }
}

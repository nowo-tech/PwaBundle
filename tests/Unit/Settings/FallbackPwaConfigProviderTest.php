<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\Settings;

use Nowo\PwaBundle\Settings\FallbackPwaConfigProvider;
use Nowo\PwaBundle\Tests\Support\TestVapidKeys;
use PHPUnit\Framework\TestCase;

final class FallbackPwaConfigProviderTest extends TestCase
{
    public function testDefaultsAreTheConfigurationDefaults(): void
    {
        $provider = new FallbackPwaConfigProvider();

        self::assertTrue($provider->vapid()->isEmpty());
        self::assertSame(3600, $provider->manifestCacheMaxAge());
        self::assertSame(0, $provider->serviceWorkerCacheMaxAge());
    }

    public function testServesTheConfiguredValues(): void
    {
        $pair     = TestVapidKeys::pair();
        $provider = new FallbackPwaConfigProvider($pair['publicKey'], $pair['privateKey'], 'mailto:ops@example.com', 60, 30);

        self::assertSame($pair['publicKey'], $provider->vapid()->publicKey);
        self::assertSame($pair['privateKey'], $provider->vapid()->privateKey());
        self::assertSame('mailto:ops@example.com', $provider->vapid()->subject);
        self::assertSame(60, $provider->manifestCacheMaxAge());
        self::assertSame(30, $provider->serviceWorkerCacheMaxAge());
    }
}

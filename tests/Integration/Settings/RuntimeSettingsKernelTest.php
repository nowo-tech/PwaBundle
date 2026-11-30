<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Integration\Settings;

use Nowo\PwaBundle\Settings\FallbackPwaConfigProvider;
use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\VapidCredentials;
use Nowo\PwaBundle\Tests\Support\MutablePwaConfigProvider;
use Nowo\PwaBundle\Tests\Support\TestVapidKeys;
use Nowo\PwaBundle\WebPush\WebPushSenderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Filesystem\Filesystem;

use function putenv;
use function sys_get_temp_dir;

/**
 * 1.18 (REQ-RUNTIME-004) on a real kernel: the default provider keeps the configuration behaviour, a host alias
 * replaces the provider, and a value changed in the host store reaches the next request of the same kept-alive kernel
 * (no services resetter, no container rebuild: FrankenPHP worker mode, REQ-RUNTIME-002).
 */
final class RuntimeSettingsKernelTest extends TestCase
{
    private ?RuntimeSettingsTestKernel $kernel = null;

    protected function setUp(): void
    {
        $pair                         = TestVapidKeys::pair('env');
        $_SERVER['VAPID_PUBLIC_KEY']  = $_ENV['VAPID_PUBLIC_KEY'] = $pair['publicKey'];
        $_SERVER['VAPID_PRIVATE_KEY'] = $_ENV['VAPID_PRIVATE_KEY'] = $pair['privateKey'];
        putenv('VAPID_PUBLIC_KEY=' . $pair['publicKey']);
        putenv('VAPID_PRIVATE_KEY=' . $pair['privateKey']);
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        unset($_SERVER['VAPID_PUBLIC_KEY'], $_ENV['VAPID_PUBLIC_KEY'], $_SERVER['VAPID_PRIVATE_KEY'], $_ENV['VAPID_PRIVATE_KEY']);
        putenv('VAPID_PUBLIC_KEY');
        putenv('VAPID_PRIVATE_KEY');
        (new Filesystem())->remove(sys_get_temp_dir() . '/nowo-pwa-settings-kernel');
    }

    public function testDefaultProviderServesTheConfigurationAndEnv(): void
    {
        $client    = $this->client(false);
        $container = $client->getContainer();

        self::assertInstanceOf(FallbackPwaConfigProvider::class, $container->get(PwaConfigProviderInterface::class));
        $sender = $container->get(WebPushSenderInterface::class);
        self::assertInstanceOf(WebPushSenderInterface::class, $sender);
        self::assertTrue($sender->isConfigured());
        self::assertSame(TestVapidKeys::pair('env')['publicKey'], $sender->getPublicKey());

        $client->request('GET', '/manifest.webmanifest');
        self::assertSame('max-age=900, public', $client->getResponse()->headers->get('Cache-Control'));
        $client->request('GET', '/sw.js');
        self::assertSame('must-revalidate, no-cache, no-store, private', $client->getResponse()->headers->get('Cache-Control'));
    }

    public function testHostAliasReplacesTheProviderAndChangesReachTheNextRequest(): void
    {
        $client    = $this->client(true);
        $container = $client->getContainer();
        $provider  = $container->get(PwaConfigProviderInterface::class);
        self::assertInstanceOf(MutablePwaConfigProvider::class, $provider);
        $sender = $container->get(WebPushSenderInterface::class);
        self::assertInstanceOf(WebPushSenderInterface::class, $sender);

        // The host store has no key pair yet: Web Push fails closed although .env has one.
        self::assertFalse($sender->isConfigured());

        $db = TestVapidKeys::pair('db');
        for ($round = 1; $round <= 50; ++$round) {
            $provider->manifestCacheMaxAge = $round;
            $provider->vapid               = $round % 2 === 0 ? new VapidCredentials($db['publicKey'], $db['privateKey']) : new VapidCredentials('', '');

            $client->request('GET', '/manifest.webmanifest');
            self::assertSame('max-age=' . $round . ', public', $client->getResponse()->headers->get('Cache-Control'));
            self::assertSame($round % 2 === 0 ? $db['publicKey'] : null, $sender->getPublicKey());
        }
    }

    private function client(bool $hostProvider): KernelBrowser
    {
        $this->kernel = new RuntimeSettingsTestKernel($hostProvider);
        $this->kernel->boot();
        $client = new KernelBrowser($this->kernel);
        $client->disableReboot();

        return $client;
    }
}

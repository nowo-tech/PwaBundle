<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\Controller;

use Nowo\PwaBundle\Controller\PwaController;
use Nowo\PwaBundle\Service\ManifestBuilder;
use Nowo\PwaBundle\Service\ServiceWorkerScriptBuilder;
use Nowo\PwaBundle\Settings\PwaSettings;
use Nowo\PwaBundle\Tests\Support\MutablePwaConfigProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

use const PHP_INT_MAX;

/**
 * 1.18 (REQ-RUNTIME-004): the cache lifetimes come from the settings port on every response and are clamped.
 */
final class PwaControllerCacheSettingsTest extends TestCase
{
    public function testWithoutProviderTheConfigurationArrayIsUsed(): void
    {
        $controller = $this->controller(null, ['manifest_cache_max_age' => 120, 'service_worker_cache_max_age' => 0]);

        self::assertSame('max-age=120, public', $this->manifestCacheControl($controller));
        self::assertSame('must-revalidate, no-cache, no-store, private', $this->serviceWorkerCacheControl($controller));
    }

    public function testProviderValuesWinAndChangesApplyToTheNextResponse(): void
    {
        $provider   = new MutablePwaConfigProvider(3600, 0);
        $controller = $this->controller($provider, ['manifest_cache_max_age' => 1, 'service_worker_cache_max_age' => 1]);

        self::assertSame('max-age=3600, public', $this->manifestCacheControl($controller));
        self::assertSame('must-revalidate, no-cache, no-store, private', $this->serviceWorkerCacheControl($controller));

        $provider->manifestCacheMaxAge      = 0;
        $provider->serviceWorkerCacheMaxAge = 300;

        self::assertSame('must-revalidate, no-cache, no-store, private', $this->manifestCacheControl($controller));
        self::assertSame('max-age=300, private', $this->serviceWorkerCacheControl($controller));
    }

    public function testInvalidProviderValuesAreClamped(): void
    {
        $provider   = new MutablePwaConfigProvider(PHP_INT_MAX, -10);
        $controller = $this->controller($provider, []);

        self::assertSame('max-age=' . PwaSettings::MAX_AGE_LIMIT . ', public', $this->manifestCacheControl($controller));
        self::assertSame('must-revalidate, no-cache, no-store, private', $this->serviceWorkerCacheControl($controller));
    }

    private function manifestCacheControl(PwaController $controller): ?string
    {
        return $controller->manifest(Request::create('https://example.test/manifest.webmanifest'))->headers->get('Cache-Control');
    }

    private function serviceWorkerCacheControl(PwaController $controller): ?string
    {
        return $controller->serviceWorker(Request::create('https://example.test/sw.js'))->headers->get('Cache-Control');
    }

    /**
     * @param array<string, mixed> $http
     */
    private function controller(?MutablePwaConfigProvider $provider, array $http): PwaController
    {
        return new PwaController(
            true,
            new ManifestBuilder(),
            new ServiceWorkerScriptBuilder(),
            ['name' => 'App', 'start_url' => '/'],
            ['precache_urls' => ['/'], 'offline_url' => '/offline'],
            $http,
            ['head' => '', 'install_prompt' => '', 'offline' => ''],
            ['offline' => ['path' => '/offline', 'name' => 'nowo_pwa_offline']],
            configProvider: $provider,
        );
    }
}

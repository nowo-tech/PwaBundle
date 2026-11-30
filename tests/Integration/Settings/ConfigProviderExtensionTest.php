<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Integration\Settings;

use Nowo\InstanceSettingsBundle\NowoInstanceSettingsBundle;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\PwaBundle\Controller\PwaController;
use Nowo\PwaBundle\DependencyInjection\PwaExtension;
use Nowo\PwaBundle\Settings\FallbackPwaConfigProvider;
use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\PwaConfigResolver;
use Nowo\PwaBundle\Settings\PwaSettingsSection;
use Nowo\PwaBundle\WebPush\MinishlinkWebPushSender;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;

/**
 * 1.18 (REQ-RUNTIME-004): wiring of the settings port.
 */
final class ConfigProviderExtensionTest extends TestCase
{
    public function testDefaultIsTheConfigurationProvider(): void
    {
        $container = $this->load(['http' => ['manifest_cache_max_age' => 10], 'web_push' => ['vapid' => ['public_key' => '%env(VAPID_PUBLIC_KEY)%']]]);

        self::assertSame(FallbackPwaConfigProvider::class, (string) $container->getAlias(PwaConfigProviderInterface::class));
        self::assertTrue($container->getAlias(PwaConfigProviderInterface::class)->isPublic());
        $definition = $container->getDefinition(FallbackPwaConfigProvider::class);
        self::assertSame(10, $definition->getArgument('$manifestCacheMaxAge'));
        self::assertSame(0, $definition->getArgument('$serviceWorkerCacheMaxAge'));
        self::assertFalse($container->hasDefinition(PwaConfigResolver::class));
        self::assertFalse($container->hasDefinition(PwaSettingsSection::class));
        self::assertSame(PwaConfigProviderInterface::class, (string) $container->getDefinition(PwaController::class)->getArgument('$configProvider'));
    }

    public function testSenderAsksThePort(): void
    {
        $container = $this->load(['web_push' => ['enabled' => true]]);

        $argument = $container->getDefinition(MinishlinkWebPushSender::class)->getArgument('$configProvider');
        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame(PwaConfigProviderInterface::class, (string) $argument);
    }

    public function testInstanceSettingsOptInRequiresTheBundle(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('requires nowo-tech/instance-settings-bundle');

        $this->load(['settings' => ['instance_settings' => true]]);
    }

    public function testInstanceSettingsOptInRegistersTheResolverAndTheSection(): void
    {
        $container = $this->load(['settings' => ['instance_settings' => true]], ['NowoInstanceSettingsBundle' => NowoInstanceSettingsBundle::class]);

        self::assertSame(PwaConfigResolver::class, (string) $container->getAlias(PwaConfigProviderInterface::class));
        self::assertSame(InstanceSettingsInterface::class, (string) $container->getDefinition(PwaConfigResolver::class)->getArgument('$settings'));
        self::assertSame(FallbackPwaConfigProvider::class, (string) $container->getDefinition(PwaConfigResolver::class)->getArgument('$fallback'));
        self::assertTrue($container->getDefinition(PwaSettingsSection::class)->hasTag(PwaExtension::INSTANCE_SETTINGS_SECTION_TAG));
    }

    public function testInstanceSettingsExtensionAloneIsEnough(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->registerExtension(new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'nowo_instance_settings';
            }
        });
        (new PwaExtension())->load([['settings' => ['instance_settings' => true]]], $container);

        self::assertSame(PwaConfigResolver::class, (string) $container->getAlias(PwaConfigProviderInterface::class));
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, string> $bundles
     */
    private function load(array $config, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.bundles', $bundles);
        (new PwaExtension())->load([$config], $container);

        return $container;
    }
}

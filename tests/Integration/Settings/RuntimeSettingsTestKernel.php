<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Integration\Settings;

use Nowo\PwaBundle\PwaBundle;
use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Tests\Integration\NoopServicesResetter;
use Nowo\PwaBundle\Tests\Support\MutablePwaConfigProvider;
use Nowo\UiKitBundle\NowoUiKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

use function dirname;
use function sys_get_temp_dir;

/**
 * Host for the runtime settings tests (1.18, REQ-RUNTIME-004). `$hostProvider`: the host aliases
 * {@see PwaConfigProviderInterface} to its own {@see MutablePwaConfigProvider}. The services resetter is removed, so
 * nothing resets services between requests (FrankenPHP worker mode with kernel reset false, REQ-RUNTIME-002).
 *
 * VAPID keys come from the VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY env variables (set by the test at runtime).
 */
final class RuntimeSettingsTestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private readonly bool $hostProvider)
    {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new TwigExtraBundle();
        yield new NowoUiKitBundle();
        yield new PwaBundle();
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__, 3);
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/nowo-pwa-settings-kernel/' . ($this->hostProvider ? 'host' : 'config') . '/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/nowo-pwa-settings-kernel/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->register('services_resetter', NoopServicesResetter::class)->setPublic(true);
            }
        });
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret'                => 'not-a-real-secret',
            'test'                  => true,
            'http_method_override'  => false,
            'handle_all_throwables' => true,
            'router'                => ['utf8' => true],
            'php_errors'            => ['log' => false],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('nowo_pwa', [
            'web_push' => [
                'enabled' => true,
                'vapid'   => [
                    'public_key'  => '%env(VAPID_PUBLIC_KEY)%',
                    'private_key' => '%env(VAPID_PRIVATE_KEY)%',
                    'subject'     => 'mailto:ops@example.com',
                ],
            ],
            'http' => ['manifest_cache_max_age' => 900],
        ]);

        if ($this->hostProvider) {
            $services = $container->services();
            $services->set(MutablePwaConfigProvider::class)->public();
            $services->alias(PwaConfigProviderInterface::class, MutablePwaConfigProvider::class)->public();
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'nowo_pwa');
    }
}

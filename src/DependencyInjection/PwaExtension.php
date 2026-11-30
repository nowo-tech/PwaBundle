<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\DependencyInjection;

use Nowo\Brand\Contract\BrandProviderInterface;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\PwaBundle\Brand\BrandManifestOverlayProvider;
use Nowo\PwaBundle\Brand\PwaBrand;
use Nowo\PwaBundle\Controller\PushTestController;
use Nowo\PwaBundle\Service\ManifestOverlayProviderInterface;
use Nowo\PwaBundle\Settings\FallbackPwaConfigProvider;
use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\PwaConfigResolver;
use Nowo\PwaBundle\Settings\PwaSettingsSection;
use Nowo\PwaBundle\WebPush\MinishlinkWebPushSender;
use Nowo\PwaBundle\WebPush\PushRecipientSubscriptionProviderInterface;
use Nowo\PwaBundle\WebPush\WebPushEndpointGuard;
use Nowo\PwaBundle\WebPush\WebPushHttpClientFactory;
use Nowo\PwaBundle\WebPush\WebPushRequirements;
use Nowo\PwaBundle\WebPush\WebPushSenderInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use RuntimeException;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

use function array_values;
use function interface_exists;
use function is_array;
use function sprintf;

/**
 * Loads PwaBundle services and framework asset package configuration.
 */
final class PwaExtension extends Extension implements PrependExtensionInterface
{
    /** Tag of Instance Settings sections (NowoInstanceSettingsBundle::SECTION_TAG; a literal so the bundle stays optional). */
    public const INSTANCE_SETTINGS_SECTION_TAG = 'nowo_instance_settings.section';

    public function __construct(
        private readonly ?WebPushRequirements $webPushRequirements = null,
    ) {
    }

    /**
     * @param array<int, array<string, mixed>> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config        = $this->processConfiguration($configuration, $configs);

        $config['service_worker'] = $this->resolveServiceWorkerAppendScript($config['service_worker']);

        $container->setParameter('nowo_pwa.enabled', $config['enabled']);
        $container->setParameter('nowo_pwa.route_prefix', $config['route_prefix']);
        $container->setParameter('nowo_pwa.manifest', $config['manifest']);
        $container->setParameter('nowo_pwa.meta', $config['meta']);
        $container->setParameter('nowo_pwa.service_worker', $config['service_worker']);
        $container->setParameter('nowo_pwa.install_prompt', $config['install_prompt']);
        $container->setParameter('nowo_pwa.install_links', $config['install_links']);
        $container->setParameter('nowo_pwa.client', $config['client']);
        $container->setParameter('nowo_pwa.http', $config['http']);
        $container->setParameter('nowo_pwa.route_targeting', $config['route_targeting']);
        $container->setParameter('nowo_pwa.routes', $config['routes']);
        $container->setParameter('nowo_pwa.brand', $config['brand']);
        // REQ-UI-003: web_ui.templates (1.x templates.* copied there by the configuration); the parameter keeps its name.
        $container->setParameter('nowo_pwa.templates', $config['web_ui']['templates']);
        $container->setParameter('nowo_pwa.web_ui.layout_template', $config['web_ui']['layout_template']);
        $container->setParameter(
            'nowo_pwa.http.strip_set_cookie_on_bootstrap',
            (bool) ($config['http']['strip_set_cookie_on_bootstrap'] ?? true),
        );
        $container->setParameter('nowo_pwa.bootstrap_paths', [
            (string) $config['routes']['manifest']['path'],
            (string) $config['routes']['service_worker']['path'],
        ]);

        /** @var array{enabled: bool, vapid: array{public_key: string, private_key: string, subject: string}, timeout: float, connect_timeout: float, allowed_endpoint_hosts: list<string>, test_notification: array<string, mixed>} $webPush */
        $webPush     = $config['web_push'];
        $testEnabled = $webPush['enabled'] && (bool) $webPush['test_notification']['enabled'];
        $container->setParameter('nowo_pwa.web_push.test_notification.enabled', $testEnabled);
        $container->setParameter('nowo_pwa.web_push.client', [
            'enabled'       => $webPush['enabled'],
            'test_enabled'  => $testEnabled,
            'test_route'    => (string) $config['routes']['push_test']['name'],
            'csrf_token_id' => (string) $webPush['test_notification']['csrf_token_id'],
        ]);

        $container->registerForAutoconfiguration(ManifestOverlayProviderInterface::class)
            ->addTag(ManifestOverlayProviderInterface::TAG);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');

        $this->registerBrand($container, $config['brand']);
        $this->registerConfigProvider($container, $webPush['vapid'], $config['http'], (bool) $config['settings']['instance_settings']);

        if ($webPush['enabled']) {
            $this->registerWebPush($container, $webPush, $testEnabled, $config['service_worker']);
        }

        if ($container->hasParameter('kernel.debug') && $container->getParameter('kernel.debug')) {
            $loader->load('data_collector.yaml');
        }
    }

    /**
     * 1.18 (REQ-RUNTIME-004): the runtime settings port. The default is the bundle configuration; with
     * `settings.instance_settings: true` the `pwa` Instance Settings section over it. A host alias wins (its services
     * load after this extension).
     *
     * @param array{public_key: string, private_key: string, subject: string} $vapid
     * @param array<string, mixed> $http
     */
    private function registerConfigProvider(ContainerBuilder $container, array $vapid, array $http, bool $instanceSettings): void
    {
        $container->register(FallbackPwaConfigProvider::class, FallbackPwaConfigProvider::class)
            ->setArguments([
                '$vapidPublicKey'           => $vapid['public_key'],
                '$vapidPrivateKey'          => $vapid['private_key'],
                '$vapidSubject'             => $vapid['subject'],
                '$manifestCacheMaxAge'      => $http['manifest_cache_max_age'],
                '$serviceWorkerCacheMaxAge' => $http['service_worker_cache_max_age'],
            ]);

        if (!$instanceSettings) {
            $container->setAlias(PwaConfigProviderInterface::class, FallbackPwaConfigProvider::class)->setPublic(true);

            return;
        }

        if (!$this->hasInstanceSettings($container)) {
            throw new InvalidConfigurationException('nowo_pwa.settings.instance_settings: true requires nowo-tech/instance-settings-bundle (NowoInstanceSettingsBundle registered).');
        }

        $container->register(PwaConfigResolver::class, PwaConfigResolver::class)
            ->setArguments([
                '$settings' => new Reference(InstanceSettingsInterface::class),
                '$fallback' => new Reference(FallbackPwaConfigProvider::class),
                '$logger'   => new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]);
        $container->setAlias(PwaConfigProviderInterface::class, PwaConfigResolver::class)->setPublic(true);

        $container->register(PwaSettingsSection::class, PwaSettingsSection::class)
            ->setArguments(['$fallbacks' => new Reference(FallbackPwaConfigProvider::class)])
            ->addTag(self::INSTANCE_SETTINGS_SECTION_TAG);
    }

    /**
     * NowoInstanceSettingsBundle is registered (or its extension is loaded).
     */
    private function hasInstanceSettings(ContainerBuilder $container): bool
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return (is_array($bundles) && isset($bundles['NowoInstanceSettingsBundle'])) || $container->hasExtension('nowo_instance_settings');
    }

    /**
     * Spec 220 S4: the brand consumer and its manifest overlay, only with `brand.mode: auto` and brand-contracts
     * installed. The provider is an optional reference: without a BrandProviderInterface service the consumer reads
     * no brand and every output stays the configuration.
     *
     * @param array{mode: string, override_name: bool} $brand
     */
    private function registerBrand(ContainerBuilder $container, array $brand): void
    {
        if ($brand['mode'] !== Configuration::BRAND_AUTO || !interface_exists(BrandProviderInterface::class)) {
            return;
        }

        $container->register(PwaBrand::class, PwaBrand::class)
            ->setArguments([
                '$provider'     => new Reference(BrandProviderInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                '$overrideName' => $brand['override_name'],
                '$logger'       => new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]);

        $container->register(BrandManifestOverlayProvider::class, BrandManifestOverlayProvider::class)
            ->setArguments([new Reference(PwaBrand::class)])
            ->addTag(ManifestOverlayProviderInterface::TAG, ['priority' => PwaBrand::OVERLAY_PRIORITY]);
    }

    /**
     * Registers the Web Push sender (and the test-notification controller) after fail-fast dependency checks.
     *
     * @param array{enabled: bool, vapid: array{public_key: string, private_key: string, subject: string}, timeout: float, connect_timeout: float, allowed_endpoint_hosts: list<string>, test_notification: array<string, mixed>} $webPush
     * @param array<string, mixed> $serviceWorker
     */
    private function registerWebPush(ContainerBuilder $container, array $webPush, bool $testEnabled, array $serviceWorker): void
    {
        $requirements = $this->webPushRequirements ?? new WebPushRequirements();
        $requirements->assertSatisfied();

        $container->register(WebPushEndpointGuard::class, WebPushEndpointGuard::class)
            ->setArgument('$allowedHostSuffixes', $webPush['allowed_endpoint_hosts']);

        $container->register(WebPushHttpClientFactory::class, WebPushHttpClientFactory::class)
            ->setArguments([
                '$timeout'        => (float) $webPush['timeout'],
                '$connectTimeout' => (float) $webPush['connect_timeout'],
            ]);

        $container->register(MinishlinkWebPushSender::class, MinishlinkWebPushSender::class)
            ->setArguments([
                '$endpointGuard'     => new Reference(WebPushEndpointGuard::class),
                '$httpClient'        => new Reference(ClientInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                '$requestFactory'    => new Reference(RequestFactoryInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                '$streamFactory'     => new Reference(StreamFactoryInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                '$logger'            => new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                '$httpClientFactory' => new Reference(WebPushHttpClientFactory::class),
                // 1.18: VAPID credentials resolved per send through the settings port (REQ-RUNTIME-004).
                '$configProvider' => new Reference(PwaConfigProviderInterface::class),
            ]);
        $container->setAlias(WebPushSenderInterface::class, MinishlinkWebPushSender::class)->setPublic(true);

        if (!$testEnabled) {
            return;
        }

        $requirements->assertSecurityAvailable();

        $defaults = is_array($serviceWorker['web_push_defaults'] ?? null) ? $serviceWorker['web_push_defaults'] : [];
        $test     = $webPush['test_notification'];
        unset($test['enabled']);
        $test['roles'] = array_values((array) $test['roles']);
        foreach (['url', 'icon', 'badge'] as $key) {
            $test[$key] ??= isset($defaults[$key]) ? (string) $defaults[$key] : null;
        }

        // $subscriptionProvider: replaced by PushSubscriptionProviderPass with the deprecated port's adapter when only
        // that one exists.
        $controller = new Definition(PushTestController::class, [
            '$sender'               => new Reference(WebPushSenderInterface::class),
            '$subscriptionProvider' => new Reference(PushRecipientSubscriptionProviderInterface::class),
            '$tokenStorage'         => new Reference('security.token_storage'),
            '$authorizationChecker' => new Reference('security.authorization_checker'),
            '$csrfTokenManager'     => new Reference('security.csrf.token_manager'),
            '$urlGenerator'         => new Reference('router'),
            '$config'               => $test,
            '$translator'           => new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            '$logger'               => new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]);
        $controller->setPublic(true)->addTag('controller.service_arguments');
        $container->setDefinition(PushTestController::class, $controller);
    }

    /**
     * Merge kit Web Push handlers into {@code append_script} when {@code web_push} is enabled.
     *
     * @param array<string, mixed> $serviceWorker
     *
     * @return array<string, mixed>
     */
    private function resolveServiceWorkerAppendScript(array $serviceWorker): array
    {
        $parts = [];

        if (!empty($serviceWorker['web_push'])) {
            $parts[] = $this->loadWebPushAppendScript(
                is_array($serviceWorker['web_push_defaults'] ?? null)
                    ? $serviceWorker['web_push_defaults']
                    : [],
            );
        }

        $hostAppend = trim((string) ($serviceWorker['append_script'] ?? ''));
        if ($hostAppend !== '') {
            $parts[] = $hostAppend;
        }

        $serviceWorker['append_script'] = $parts === [] ? null : implode("\n", $parts);

        return $serviceWorker;
    }

    /**
     * @param array<string, mixed> $defaults
     */
    private function loadWebPushAppendScript(array $defaults): string
    {
        $path   = __DIR__ . '/../Resources/js/web_push_sw_append.js';
        $script = file_get_contents($path);
        if ($script === false || $script === '') {
            // @codeCoverageIgnoreStart
            throw new RuntimeException(sprintf('Unable to read PwaBundle Web Push SW append script at "%s".', $path));
            // @codeCoverageIgnoreEnd
        }

        $replacements = [
            '__NOWO_PWA_PUSH_TITLE__' => $this->jsStringLiteral((string) ($defaults['title'] ?? 'Notification')),
            '__NOWO_PWA_PUSH_ICON__'  => $this->jsStringLiteral((string) ($defaults['icon'] ?? '/icons/icon-192.png')),
            '__NOWO_PWA_PUSH_BADGE__' => $this->jsStringLiteral((string) ($defaults['badge'] ?? '/icons/icon-192.png')),
            '__NOWO_PWA_PUSH_URL__'   => $this->jsStringLiteral((string) ($defaults['url'] ?? '/')),
            '__NOWO_PWA_PUSH_TAG__'   => $this->jsStringLiteral((string) ($defaults['tag'] ?? 'nowo-pwa')),
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $script);
    }

    /**
     * Encode a PHP string as a JS string literal contents (no surrounding quotes — placeholders sit inside quotes in the template).
     */
    private function jsStringLiteral(string $value): string
    {
        return str_replace(
            ['\\', "'", "\n", "\r", '</'],
            ['\\\\', "\\'", '\\n', '', '<\\/'],
            $value,
        );
    }

    /**
     * @return non-empty-string
     */
    public function getAlias(): string
    {
        return Configuration::ALIAS;
    }

    /**
     * Registers the bundle asset package before the FrameworkExtension processes assets.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('framework')) {
            return;
        }

        $container->prependExtensionConfig('framework', [
            'assets' => [
                'packages' => [
                    'nowo_pwa' => [
                        'base_path' => '/bundles/pwa',
                    ],
                ],
            ],
        ]);
    }
}

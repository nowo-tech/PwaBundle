<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Controller;

use Nowo\Brand\Contract\Brand;
use Nowo\PwaBundle\Brand\PwaBrand;
use Nowo\PwaBundle\DependencyInjection\Configuration;
use Nowo\PwaBundle\Service\ManifestBuilder;
use Nowo\PwaBundle\Service\ManifestOverlayProviderInterface;
use Nowo\PwaBundle\Service\ServiceWorkerScriptBuilder;
use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\PwaSettings;
use Nowo\PwaBundle\View\OfflinePage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function hash;
use function sprintf;
use function substr;

final class PwaController extends AbstractController
{
    /**
     * @param array<string, mixed> $manifestConfig
     * @param array<string, mixed> $serviceWorkerConfig
     * @param array<string, mixed> $httpConfig
     * @param array{head: string, install_prompt: string, offline: string} $templates web_ui.templates
     * @param array<string, array{path: string, name: string}> $routes
     * @param iterable<ManifestOverlayProviderInterface> $manifestOverlayProviders
     * @param string|null $offlineLayout web_ui.layout_template (null = UiKit status layout)
     * @param PwaBrand|null $brand brand consumer (spec 220 S4); null when `brand.mode: off` or brand-contracts is absent
     * @param PwaConfigProviderInterface|null $configProvider runtime cache lifetimes (1.18); null = `$httpConfig`
     */
    public function __construct(
        private readonly bool $enabled,
        private readonly ManifestBuilder $manifestBuilder,
        private readonly ServiceWorkerScriptBuilder $serviceWorkerScriptBuilder,
        private readonly array $manifestConfig,
        private readonly array $serviceWorkerConfig,
        private readonly array $httpConfig,
        private readonly array $templates,
        private readonly array $routes,
        private readonly iterable $manifestOverlayProviders = [],
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
        private readonly ?string $offlineLayout = null,
        private readonly ?PwaBrand $brand = null,
        private readonly ?PwaConfigProviderInterface $configProvider = null,
    ) {
    }

    public function manifest(Request $request): JsonResponse
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException('PWA is disabled.');
        }

        $startUrlPath = (string) ($this->manifestConfig['start_url'] ?? '/');
        $absolute     = (bool) ($this->manifestConfig['absolute_start_url'] ?? true);
        $startUrl     = $absolute
            ? $request->getSchemeAndHttpHost() . $startUrlPath
            : $startUrlPath;

        $manifest = $this->manifestBuilder->build($this->manifestConfig, $startUrl);

        foreach ($this->manifestOverlayProviders as $provider) {
            $manifest = $provider->overlay($manifest);
        }

        $response = new JsonResponse($manifest);
        $response->headers->set('Content-Type', 'application/manifest+json');
        $this->applyCacheHeaders(
            $response,
            PwaSettings::clampMaxAge($this->configProvider?->manifestCacheMaxAge() ?? (int) ($this->httpConfig['manifest_cache_max_age'] ?? 3600)),
            (bool) ($this->httpConfig['manifest_public_cache'] ?? true),
        );

        // Spec 220 S4: with a brand, the ETag follows Brand::$version (and the body, so config and host overlays
        // count too); a matching If-None-Match gets a 304. Without a brand no ETag is set, as before 1.15.
        $brand = $this->brand?->current();
        if ($brand instanceof Brand) {
            $response->setEtag($brand->version . '-' . substr(hash('sha256', (string) $response->getContent()), 0, 16));
            $response->isNotModified($request);
        }

        return $response;
    }

    public function serviceWorker(Request $request): Response
    {
        if (!$this->enabled || !($this->serviceWorkerConfig['enabled'] ?? true)) {
            throw $this->createNotFoundException('Service worker is disabled.');
        }

        $script = $this->serviceWorkerScriptBuilder->build($this->serviceWorkerConfig, $this->resolveOfflineUrl($request));

        $response = new Response($script, Response::HTTP_OK, [
            'Content-Type'           => 'application/javascript; charset=UTF-8',
            'Service-Worker-Allowed' => (string) ($this->serviceWorkerConfig['scope'] ?? '/'),
        ]);

        $this->applyCacheHeaders(
            $response,
            PwaSettings::clampMaxAge($this->configProvider?->serviceWorkerCacheMaxAge() ?? (int) ($this->httpConfig['service_worker_cache_max_age'] ?? 0)),
            false,
        );

        return $response;
    }

    public function offline(): Response
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException('PWA is disabled.');
        }

        $startUrl = (string) ($this->manifestConfig['start_url'] ?? '/');
        $retryUrl = $startUrl !== '' ? $startUrl : '/';
        $name     = (string) ($this->manifestConfig['name'] ?? 'App');

        // `page` (UiKit AuthPage) feeds the page/auth scaffold; the 1.x variables stay for host templates.
        return $this->render($this->templates['offline'], [
            'page'          => OfflinePage::create($name, $retryUrl, $this->offlineLayout ?? Configuration::OFFLINE_LAYOUT),
            'manifest_name' => $name,
            'manifest'      => $this->manifestConfig,
            'retry_url'     => $retryUrl,
        ]);
    }

    /**
     * Offline fallback URL: explicit {@code service_worker.offline_url}, else the bundle offline route
     * generated through the router (so {@code route_prefix} is honoured).
     */
    private function resolveOfflineUrl(Request $request): string
    {
        $configured = trim((string) ($this->serviceWorkerConfig['offline_url'] ?? ''));
        if ($configured !== '') {
            return $configured;
        }

        $routeName = (string) ($this->routes['offline']['name'] ?? '');
        if ($this->urlGenerator instanceof UrlGeneratorInterface && $routeName !== '') {
            return $this->urlGenerator->generate($routeName, [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $request->getSchemeAndHttpHost() . ($this->routes['offline']['path'] ?? '/offline');
    }

    private function applyCacheHeaders(Response $response, int $maxAge, bool $public): void
    {
        if ($maxAge <= 0) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');

            return;
        }

        $visibility = $public ? 'public' : 'private';
        $response->headers->set('Cache-Control', sprintf('%s, max-age=%d', $visibility, $maxAge));
    }
}

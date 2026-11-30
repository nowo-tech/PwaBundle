<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Settings;

/**
 * Source of the runtime settings of the bundle (1.18, REQ-RUNTIME-004, REQ-ARCH-001 rule 8): the Web Push VAPID
 * credentials and the HTTP cache lifetimes of the manifest and the service worker.
 *
 * The bundle asks the port on every use (each push, each manifest / service worker response), so a value changed in
 * the store applies to the next request without a container rebuild. The default implementation is
 * {@see FallbackPwaConfigProvider} (the bundle configuration, usually `%env()%`), or {@see PwaConfigResolver} (the `pwa`
 * Instance Settings section over that configuration) when `nowo_pwa.settings.instance_settings: true`. A host that keeps
 * these values elsewhere (secret manager, its own table) implements this interface and aliases it in its services.
 *
 * Implementations return raw values: the bundle validates and clamps every one of them ({@see VapidCredentials},
 * {@see PwaSettings::clampMaxAge()}). Do not memoize across requests (worker mode), or reset the memo per request.
 * The declared settings (keys, types, defaults, secret, env-only) are {@see PwaSettings::settings()}.
 */
interface PwaConfigProviderInterface
{
    /**
     * VAPID key pair and subject used to sign Web Push messages (the private key is a secret).
     */
    public function vapid(): VapidCredentials;

    /**
     * `Cache-Control` max-age in seconds of the manifest response (0 or less: no-store).
     */
    public function manifestCacheMaxAge(): int;

    /**
     * `Cache-Control` max-age in seconds of the service worker response (0 or less: no-store).
     */
    public function serviceWorkerCacheMaxAge(): int;
}

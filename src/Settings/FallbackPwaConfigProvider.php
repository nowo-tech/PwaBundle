<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Settings;

use SensitiveParameter;

/**
 * {@see PwaConfigProviderInterface} that reads only the bundle configuration (`nowo_pwa.web_push.vapid.*` and
 * `nowo_pwa.http.*_cache_max_age`, typically `%env(...)%` placeholders resolved when the service is built). Default
 * provider without Instance Settings, and the fallback of {@see PwaConfigResolver}. Stateless (worker-safe).
 */
final readonly class FallbackPwaConfigProvider implements PwaConfigProviderInterface
{
    private VapidCredentials $vapid;

    /**
     * @param string $vapidPublicKey `web_push.vapid.public_key`
     * @param string $vapidPrivateKey `web_push.vapid.private_key` (secret)
     * @param string $vapidSubject `web_push.vapid.subject`
     * @param int $manifestCacheMaxAge `http.manifest_cache_max_age`
     * @param int $serviceWorkerCacheMaxAge `http.service_worker_cache_max_age`
     */
    public function __construct(
        string $vapidPublicKey = '',
        #[SensitiveParameter]
        string $vapidPrivateKey = '',
        string $vapidSubject = '',
        private int $manifestCacheMaxAge = 3600,
        private int $serviceWorkerCacheMaxAge = 0,
    ) {
        $this->vapid = new VapidCredentials($vapidPublicKey, $vapidPrivateKey, $vapidSubject);
    }

    public function vapid(): VapidCredentials
    {
        return $this->vapid;
    }

    public function manifestCacheMaxAge(): int
    {
        return $this->manifestCacheMaxAge;
    }

    public function serviceWorkerCacheMaxAge(): int
    {
        return $this->serviceWorkerCacheMaxAge;
    }
}

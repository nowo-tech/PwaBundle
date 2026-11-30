<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Settings;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function is_string;
use function trim;

/**
 * {@see PwaConfigProviderInterface} over the `pwa` Instance Settings section, falling back to the bundle configuration
 * for every value that is not stored (1.18, `nowo_pwa.settings.instance_settings: true`).
 *
 * The VAPID key pair is read as a pair: both keys come from the section, or both from the configuration. A pair with
 * only one stored key fails closed (no push is signed with a mixed pair). When the store cannot be read the VAPID keys
 * fail closed and the cache lifetimes use the configuration. Values and secrets are never logged.
 *
 * Holds no state: every call reads the store, whose own memo lives for one request and is cleared when the section is
 * saved, so a change applies to the next request in every FrankenPHP worker (REQ-RUNTIME-002).
 */
final readonly class PwaConfigResolver implements PwaConfigProviderInterface
{
    /**
     * @param InstanceSettingsInterface $settings instance settings store
     * @param PwaConfigProviderInterface $fallback bundle configuration
     * @param LoggerInterface|null $logger store failures and incomplete key pairs (never values)
     */
    public function __construct(
        private InstanceSettingsInterface $settings,
        private PwaConfigProviderInterface $fallback,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function vapid(): VapidCredentials
    {
        try {
            $public  = $this->plain('vapid_public_key');
            $private = $this->secret('vapid_private_key');
            $subject = $this->plain('vapid_subject');
        } catch (Throwable $e) {
            $this->logger?->error('PwaBundle: the "pwa" Instance Settings section could not be read; Web Push stays off until it can ({exception_class}).', ['exception_class' => $e::class]);

            return new VapidCredentials('', '', '');
        }

        if ($public === null && $private === null) {
            $configured = $this->fallback->vapid();

            return $subject === null ? $configured : new VapidCredentials($configured->publicKey, $configured->privateKey(), $subject);
        }
        if ($public === null || $private === null) {
            $this->logger?->error('PwaBundle: the "pwa" Instance Settings section stores only one VAPID key ({missing} is empty); Web Push stays off until both keys are stored.', ['missing' => $public === null ? 'vapid_public_key' : 'vapid_private_key']);

            return new VapidCredentials('', '', '');
        }

        return new VapidCredentials($public, $private, $subject ?? $this->fallback->vapid()->subject);
    }

    public function manifestCacheMaxAge(): int
    {
        return $this->int('manifest_cache_max_age') ?? $this->fallback->manifestCacheMaxAge();
    }

    public function serviceWorkerCacheMaxAge(): int
    {
        return $this->int('service_worker_cache_max_age') ?? $this->fallback->serviceWorkerCacheMaxAge();
    }

    /** Stored plain value of `pwa.<field>` when it is a non-empty string. */
    private function plain(string $field): ?string
    {
        $value = $this->settings->getString(PwaSettings::SECTION . '.' . $field);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** Stored secret `pwa.<field>`, or null. */
    private function secret(string $field): ?string
    {
        $value = $this->settings->getSecret(PwaSettings::SECTION . '.' . $field);

        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /** Stored int `pwa.<field>`, or null (not stored, or the store cannot be read). */
    private function int(string $field): ?int
    {
        try {
            return $this->settings->getInt(PwaSettings::SECTION . '.' . $field);
        } catch (Throwable $e) {
            $this->logger?->warning('PwaBundle: the "pwa" Instance Settings section could not be read; {field} uses the bundle configuration ({exception_class}).', ['field' => $field, 'exception_class' => $e::class]);

            return null;
        }
    }
}

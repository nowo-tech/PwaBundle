<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Settings;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SectionFallbackProviderInterface;
use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\PwaBundle\PwaBundle;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * The `pwa` Instance Settings section (1.18, only with `nowo_pwa.settings.instance_settings: true`): the Web Push VAPID
 * key pair (the private key is an encrypted secret) and subject, and the HTTP cache lifetimes of the manifest and the
 * service worker. Empty fields fall back to the bundle configuration ({@see PwaConfigResolver}); the configuration
 * values are exposed to `nowo:instance-settings:seed-from-fallbacks`.
 *
 * A new VAPID key pair invalidates every existing push subscription (see docs/CONFIGURATION.md, "VAPID key rotation").
 */
final class PwaSettingsSection extends AbstractSettingsSection implements SectionFallbackProviderInterface
{
    /** URL-safe (or standard) base64, optional padding. */
    private const BASE64_PATTERN = '#^[A-Za-z0-9_\-+/]+={0,2}$#';

    /**
     * @param PwaConfigProviderInterface|null $fallbacks bundle configuration copied by the seed (null = no fallbacks)
     */
    public function __construct(
        private readonly ?PwaConfigProviderInterface $fallbacks = null,
    ) {
    }

    public function getName(): string
    {
        return PwaSettings::SECTION;
    }

    public function getLabel(): string
    {
        return 'settings.pwa.label';
    }

    public function getTranslationDomain(): string
    {
        return PwaBundle::TRANSLATION_DOMAIN;
    }

    public function getIntro(): string
    {
        return 'settings.pwa.intro';
    }

    public function getIcon(): string
    {
        return 'tabler:device-mobile';
    }

    /**
     * @return iterable<SettingField>
     */
    public function getFields(): iterable
    {
        $base64 = [new Regex(self::BASE64_PATTERN, 'Enter a base64url VAPID key.')];
        $maxAge = [new Range(min: 0, max: PwaSettings::MAX_AGE_LIMIT)];

        yield SettingField::string('vapid_public_key', null, 'settings.pwa.vapid_public_key', 'settings.pwa.vapid_public_key_help', constraints: $base64);
        yield SettingField::secret('vapid_private_key', 'settings.pwa.vapid_private_key', 'settings.pwa.vapid_private_key_help', constraints: $base64);
        yield SettingField::string('vapid_subject', null, 'settings.pwa.vapid_subject', 'settings.pwa.vapid_subject_help');
        yield SettingField::int('manifest_cache_max_age', null, 'settings.pwa.manifest_cache_max_age', 'settings.pwa.cache_max_age_help', constraints: $maxAge);
        yield SettingField::int('service_worker_cache_max_age', null, 'settings.pwa.service_worker_cache_max_age', 'settings.pwa.cache_max_age_help', constraints: $maxAge);
    }

    /**
     * The bundle configuration values for the seed (empty values are ignored by the seeder).
     *
     * @return iterable<SettingFallback>
     */
    public function getFallbacks(): iterable
    {
        if (!$this->fallbacks instanceof PwaConfigProviderInterface) {
            return [];
        }
        $vapid = $this->fallbacks->vapid();

        return [
            SettingFallback::plain('vapid_public_key', $vapid->publicKey),
            SettingFallback::secret('vapid_private_key', $vapid->privateKey()),
            SettingFallback::plain('vapid_subject', $vapid->subject),
            SettingFallback::plain('manifest_cache_max_age', $this->fallbacks->manifestCacheMaxAge()),
            SettingFallback::plain('service_worker_cache_max_age', $this->fallbacks->serviceWorkerCacheMaxAge()),
        ];
    }
}

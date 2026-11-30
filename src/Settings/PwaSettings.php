<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Settings;

use Nowo\PwaBundle\WebPush\WebPushEndpointGuard;
use Nowo\PwaBundle\WebPush\WebPushHttpClientFactory;

use function max;
use function min;

/**
 * Declared env-style settings of the bundle (1.18, REQ-RUNTIME-004 rule 5), the same list as the table in
 * `docs/CONFIGURATION.md` ("Runtime settings"). A host reads {@see self::settings()} to build its settings screen or to
 * seed a store generically.
 *
 * `field` is the `pwa` Instance Settings field that serves the key (null: the key never comes from the database).
 * `env_only` keys are compile-time wiring or security controls: they stay in the bundle configuration / `.env`, and no
 * provider value is read for them.
 */
final class PwaSettings
{
    /** Instance Settings section name (key prefix `pwa.`). */
    public const SECTION = 'pwa';

    /**
     * Upper bound of a cache max-age (RFC 9111 §1.2.2: caches treat larger delta-seconds as 2^31).
     */
    public const MAX_AGE_LIMIT = 2147483647;

    /**
     * @var array<string, array{type: string, default: bool|float|int|list<string>|string, secret: bool, env_only: bool, field: string|null}>
     */
    public const DEFINITIONS = [
        'web_push.vapid.public_key'         => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => false, 'field' => 'vapid_public_key'],
        'web_push.vapid.private_key'        => ['type' => 'string', 'default' => '', 'secret' => true, 'env_only' => false, 'field' => 'vapid_private_key'],
        'web_push.vapid.subject'            => ['type' => 'string', 'default' => '', 'secret' => false, 'env_only' => false, 'field' => 'vapid_subject'],
        'http.manifest_cache_max_age'       => ['type' => 'int', 'default' => 3600, 'secret' => false, 'env_only' => false, 'field' => 'manifest_cache_max_age'],
        'http.service_worker_cache_max_age' => ['type' => 'int', 'default' => 0, 'secret' => false, 'env_only' => false, 'field' => 'service_worker_cache_max_age'],
        'settings.instance_settings'        => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'field' => null],
        'web_push.enabled'                  => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'field' => null],
        'web_push.allowed_endpoint_hosts'   => ['type' => 'list', 'default' => WebPushEndpointGuard::DEFAULT_ALLOWED_HOST_SUFFIXES, 'secret' => false, 'env_only' => true, 'field' => null],
        'web_push.timeout'                  => ['type' => 'float', 'default' => WebPushHttpClientFactory::DEFAULT_TIMEOUT, 'secret' => false, 'env_only' => true, 'field' => null],
        'web_push.connect_timeout'          => ['type' => 'float', 'default' => WebPushHttpClientFactory::DEFAULT_CONNECT_TIMEOUT, 'secret' => false, 'env_only' => true, 'field' => null],
        'install_prompt.dismiss_key'        => ['type' => 'string', 'default' => 'nowo_pwa_install_dismissed', 'secret' => false, 'env_only' => true, 'field' => null],
        'install_prompt.dismiss_days'       => ['type' => 'int', 'default' => 7, 'secret' => false, 'env_only' => true, 'field' => null],
        'install_prompt.never_dismiss_key'  => ['type' => 'string', 'default' => 'nowo_pwa_install_never', 'secret' => false, 'env_only' => true, 'field' => null],
    ];

    /**
     * The declared settings keyed by configuration path (under `nowo_pwa`).
     *
     * @return array<string, array{type: string, default: bool|float|int|list<string>|string, secret: bool, env_only: bool, field: string|null}>
     */
    public static function settings(): array
    {
        return self::DEFINITIONS;
    }

    /**
     * Clamps a cache max-age received from a provider to `[0, MAX_AGE_LIMIT]` (0 means no-store).
     */
    public static function clampMaxAge(int $seconds): int
    {
        return min(max($seconds, 0), self::MAX_AGE_LIMIT);
    }
}

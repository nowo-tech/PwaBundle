<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\Settings;

use Nowo\PwaBundle\DependencyInjection\Configuration;
use Nowo\PwaBundle\Settings\PwaSettings;
use Nowo\PwaBundle\WebPush\WebPushEndpointGuard;
use Nowo\PwaBundle\WebPush\WebPushHttpClientFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

use function array_filter;
use function array_keys;
use function explode;
use function file_get_contents;
use function preg_match_all;

use const PHP_INT_MAX;
use const PHP_INT_MIN;

final class PwaSettingsTest extends TestCase
{
    public function testSettingsAreTheDeclaredMap(): void
    {
        self::assertSame(PwaSettings::DEFINITIONS, PwaSettings::settings());
    }

    public function testInstallPromptKeysAndWiringAreEnvOnly(): void
    {
        $settings = PwaSettings::settings();

        foreach (['install_prompt.dismiss_key', 'install_prompt.never_dismiss_key', 'install_prompt.dismiss_days', 'web_push.enabled', 'web_push.allowed_endpoint_hosts', 'settings.instance_settings'] as $key) {
            self::assertTrue($settings[$key]['env_only'], $key);
            self::assertNull($settings[$key]['field'], $key);
        }
        foreach (array_filter($settings, static fn (array $s): bool => !$s['env_only']) as $key => $setting) {
            self::assertNotNull($setting['field'], $key);
        }
        self::assertTrue($settings['web_push.vapid.private_key']['secret']);
        self::assertSame(['web_push.vapid.private_key'], array_keys(array_filter($settings, static fn (array $s): bool => $s['secret'])));
    }

    public function testDefaultsMatchTheConfigurationTree(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [[]]);

        foreach (PwaSettings::settings() as $key => $setting) {
            $value = $config;
            foreach (explode('.', $key) as $part) {
                $value = $value[$part];
            }
            self::assertSame($setting['default'], $value, $key);
        }
        self::assertSame(WebPushEndpointGuard::DEFAULT_ALLOWED_HOST_SUFFIXES, PwaSettings::settings()['web_push.allowed_endpoint_hosts']['default']);
        self::assertSame(WebPushHttpClientFactory::DEFAULT_TIMEOUT, PwaSettings::settings()['web_push.timeout']['default']);
    }

    public function testConfigurationDocsDeclareEverySetting(): void
    {
        $docs = (string) file_get_contents(__DIR__ . '/../../../docs/CONFIGURATION.md');
        preg_match_all('/^\| `([a-z_.]+)` \| (string|int|bool|float|list) \|/m', $docs, $matches);

        self::assertSame(array_keys(PwaSettings::settings()), $matches[1]);
    }

    public function testClampMaxAge(): void
    {
        self::assertSame(0, PwaSettings::clampMaxAge(-5));
        self::assertSame(0, PwaSettings::clampMaxAge(PHP_INT_MIN));
        self::assertSame(3600, PwaSettings::clampMaxAge(3600));
        self::assertSame(PwaSettings::MAX_AGE_LIMIT, PwaSettings::clampMaxAge(PHP_INT_MAX));
    }
}

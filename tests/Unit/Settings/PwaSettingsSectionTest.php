<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\Settings;

use Nowo\InstanceSettingsBundle\Section\SettingFallback;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\PwaBundle\PwaBundle;
use Nowo\PwaBundle\Settings\FallbackPwaConfigProvider;
use Nowo\PwaBundle\Settings\PwaSettings;
use Nowo\PwaBundle\Settings\PwaSettingsSection;
use Nowo\PwaBundle\Tests\Support\TestVapidKeys;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

use function array_filter;
use function array_map;
use function array_values;
use function glob;
use function iterator_to_array;

final class PwaSettingsSectionTest extends TestCase
{
    public function testDescribesThePwaSection(): void
    {
        $section = new PwaSettingsSection();

        self::assertSame('pwa', $section->getName());
        self::assertSame('settings.pwa.label', $section->getLabel());
        self::assertSame(PwaBundle::TRANSLATION_DOMAIN, $section->getTranslationDomain());
        self::assertSame('settings.pwa.intro', $section->getIntro());
        self::assertSame('tabler:device-mobile', $section->getIcon());
    }

    public function testFieldsAreTheNonEnvOnlySettings(): void
    {
        $fields = iterator_to_array((new PwaSettingsSection())->getFields(), false);

        $declared = array_values(array_filter(array_map(static fn (array $s): ?string => $s['env_only'] ? null : $s['field'], PwaSettings::settings())));
        self::assertSame($declared, array_map(static fn (SettingField $f): string => $f->name, $fields));
        self::assertSame(['vapid_private_key'], array_values(array_map(static fn (SettingField $f): string => $f->name, array_filter($fields, static fn (SettingField $f): bool => $f->secret))));
    }

    public function testLabelsAreTranslatedInEveryLocale(): void
    {
        foreach (glob(__DIR__ . '/../../../src/Resources/translations/NowoPwaBundle.*.yaml') ?: [] as $file) {
            $settings = Yaml::parseFile($file)['settings']['pwa'] ?? null;
            self::assertIsArray($settings, $file);
            foreach ((new PwaSettingsSection())->getFields() as $field) {
                self::assertArrayHasKey($field->name, $settings, $file);
            }
        }
    }

    public function testFallbacksAreTheConfiguration(): void
    {
        self::assertSame([], (new PwaSettingsSection())->getFallbacks());

        $pair      = TestVapidKeys::pair();
        $fallbacks = (new PwaSettingsSection(new FallbackPwaConfigProvider($pair['publicKey'], $pair['privateKey'], 'mailto:ops@example.com', 60, 0)))->getFallbacks();
        self::assertIsArray($fallbacks);
        self::assertSame(
            ['vapid_public_key', 'vapid_private_key', 'vapid_subject', 'manifest_cache_max_age', 'service_worker_cache_max_age'],
            array_map(static fn (SettingFallback $f): string => $f->field, $fallbacks),
        );
        self::assertTrue($fallbacks[1]->secret);
        self::assertSame($pair['privateKey'], $fallbacks[1]->value());
    }
}

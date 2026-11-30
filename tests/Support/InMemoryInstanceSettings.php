<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Support;

use LogicException;
use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\File\StoredSettingFile;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use RuntimeException;

use function is_int;
use function is_string;

/**
 * In-memory {@see InstanceSettingsInterface} for tests: plain values and secrets keyed `<section>.<field>`; with
 * `$failing` every read throws (store unavailable).
 */
final class InMemoryInstanceSettings implements InstanceSettingsInterface
{
    /** @var array<string, bool|float|int|string|null> */
    public array $values = [];

    /** @var array<string, string> */
    public array $secrets = [];

    public bool $failing = false;

    public function get(string $key): bool|float|int|string|null
    {
        $this->guard();

        return $this->values[$key] ?? null;
    }

    public function getString(string $key): ?string
    {
        $value = $this->get($key);

        return is_string($value) ? $value : null;
    }

    public function getInt(string $key): ?int
    {
        $value = $this->get($key);

        return is_int($value) ? $value : null;
    }

    public function getFloat(string $key): ?float
    {
        throw new LogicException('Not used by PwaBundle.');
    }

    public function getBool(string $key): bool
    {
        throw new LogicException('Not used by PwaBundle.');
    }

    public function getSecret(string $key): ?string
    {
        $this->guard();

        return $this->secrets[$key] ?? null;
    }

    public function hasSecret(string $key): bool
    {
        return isset($this->secrets[$key]);
    }

    public function getFile(string $key): ?StoredSettingFile
    {
        throw new LogicException('Not used by PwaBundle.');
    }

    public function isOverridden(string $key): bool
    {
        return isset($this->values[$key]) || isset($this->secrets[$key]);
    }

    public function getSection(string $section): array
    {
        throw new LogicException('Not used by PwaBundle.');
    }

    public function save(string $section, array $values, string $origin = SettingsChangedEvent::ORIGIN_API): array
    {
        throw new LogicException('Not used by PwaBundle.');
    }

    private function guard(): void
    {
        if ($this->failing) {
            throw new RuntimeException('database is down');
        }
    }
}

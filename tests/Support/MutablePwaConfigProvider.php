<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Support;

use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\VapidCredentials;

/**
 * Host provider for tests: values can change between calls (a database row edited while the worker runs).
 */
final class MutablePwaConfigProvider implements PwaConfigProviderInterface
{
    public VapidCredentials $vapid;

    public function __construct(
        public int $manifestCacheMaxAge = 3600,
        public int $serviceWorkerCacheMaxAge = 0,
        ?VapidCredentials $vapid = null,
    ) {
        $this->vapid = $vapid ?? new VapidCredentials('', '');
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

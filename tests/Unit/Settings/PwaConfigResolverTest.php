<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\Settings;

use Nowo\PwaBundle\Settings\FallbackPwaConfigProvider;
use Nowo\PwaBundle\Settings\PwaConfigResolver;
use Nowo\PwaBundle\Tests\Support\InMemoryInstanceSettings;
use Nowo\PwaBundle\Tests\Support\RecordingLogger;
use Nowo\PwaBundle\Tests\Support\TestVapidKeys;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function array_column;

/**
 * The Instance-Settings-backed provider (REQ-RUNTIME-004): stored values win, the configuration fills the gaps, the key
 * pair is read as a pair, failures fail closed, nothing secret is logged and nothing is memoized.
 */
final class PwaConfigResolverTest extends TestCase
{
    private InMemoryInstanceSettings $store;

    private RecordingLogger $logger;

    private FallbackPwaConfigProvider $config;

    protected function setUp(): void
    {
        $this->store  = new InMemoryInstanceSettings();
        $this->logger = new RecordingLogger();
        $env          = TestVapidKeys::pair('env');
        $this->config = new FallbackPwaConfigProvider($env['publicKey'], $env['privateKey'], 'mailto:env@example.com', 600, 60);
    }

    public function testNothingStoredServesTheConfiguration(): void
    {
        $resolver = $this->resolver();

        self::assertSame($this->config->vapid(), $resolver->vapid());
        self::assertSame(600, $resolver->manifestCacheMaxAge());
        self::assertSame(60, $resolver->serviceWorkerCacheMaxAge());
        self::assertSame([], $this->logger->records);
    }

    public function testStoredPairAndSubjectWin(): void
    {
        $db                                       = $this->storePair('db');
        $this->store->values['pwa.vapid_subject'] = 'https://example.com/contact';

        $vapid = $this->resolver()->vapid();

        self::assertSame($db['publicKey'], $vapid->publicKey);
        self::assertSame($db['privateKey'], $vapid->privateKey());
        self::assertSame('https://example.com/contact', $vapid->subject);
        self::assertTrue($vapid->isValid());
    }

    public function testStoredPairKeepsTheConfiguredSubject(): void
    {
        $this->storePair('db');

        self::assertSame('mailto:env@example.com', $this->resolver()->vapid()->subject);
    }

    public function testStoredSubjectAloneOverridesOnlyTheSubject(): void
    {
        $this->store->values['pwa.vapid_subject'] = '  mailto:db@example.com ';

        $vapid = $this->resolver()->vapid();

        self::assertSame($this->config->vapid()->publicKey, $vapid->publicKey);
        self::assertSame($this->config->vapid()->privateKey(), $vapid->privateKey());
        self::assertSame('mailto:db@example.com', $vapid->subject);
    }

    public function testBlankStoredValuesFallBack(): void
    {
        $this->store->values['pwa.vapid_public_key']   = '   ';
        $this->store->secrets['pwa.vapid_private_key'] = ' ';

        self::assertSame($this->config->vapid(), $this->resolver()->vapid());
    }

    public function testHalfAStoredPairFailsClosedAndNamesOnlyTheField(): void
    {
        $db                                            = TestVapidKeys::pair('db');
        $this->store->secrets['pwa.vapid_private_key'] = $db['privateKey'];

        $vapid = $this->resolver()->vapid();

        self::assertTrue($vapid->isEmpty());
        self::assertFalse($vapid->isValid());
        self::assertCount(1, $this->logger->records);
        self::assertSame('error', $this->logger->records[0]['level']);
        self::assertSame(['missing' => 'vapid_public_key'], $this->logger->records[0]['context']);
        self::assertStringNotContainsString($db['privateKey'], $this->logger->dump());

        $this->store->secrets                        = [];
        $this->store->values['pwa.vapid_public_key'] = $db['publicKey'];
        self::assertTrue($this->resolver()->vapid()->isEmpty());
        self::assertSame(['missing' => 'vapid_private_key'], $this->logger->records[1]['context']);
    }

    public function testUnreadableStoreFailsClosedForVapidAndFallsBackForCacheLifetimes(): void
    {
        $this->storePair('db');
        $this->store->failing = true;

        $resolver = $this->resolver();

        self::assertTrue($resolver->vapid()->isEmpty());
        self::assertSame(600, $resolver->manifestCacheMaxAge());
        self::assertSame(60, $resolver->serviceWorkerCacheMaxAge());
        self::assertSame(['error', 'warning', 'warning'], array_column($this->logger->records, 'level'));
        self::assertSame('RuntimeException', $this->logger->records[0]['context']['exception_class']);
        self::assertStringNotContainsString('database is down', $this->logger->dump());
    }

    public function testStoredCacheLifetimesWin(): void
    {
        $this->store->values['pwa.manifest_cache_max_age']       = 0;
        $this->store->values['pwa.service_worker_cache_max_age'] = 120;

        self::assertSame(0, $this->resolver()->manifestCacheMaxAge());
        self::assertSame(120, $this->resolver()->serviceWorkerCacheMaxAge());
    }

    public function testRuntimeChangeIsVisibleOnTheNextCallWithoutRebuild(): void
    {
        $resolver = $this->resolver();
        $first    = $this->storePair('first');
        self::assertSame($first['publicKey'], $resolver->vapid()->publicKey);

        $second                                            = $this->storePair('second');
        $this->store->values['pwa.manifest_cache_max_age'] = 42;

        self::assertSame($second['publicKey'], $resolver->vapid()->publicKey);
        self::assertSame($second['privateKey'], $resolver->vapid()->privateKey());
        self::assertSame(42, $resolver->manifestCacheMaxAge());
    }

    public function testHoldsNoMutableState(): void
    {
        $class = new ReflectionClass(PwaConfigResolver::class);

        self::assertTrue($class->isReadOnly());
        self::assertTrue($class->isFinal());
    }

    private function resolver(): PwaConfigResolver
    {
        return new PwaConfigResolver($this->store, $this->config, $this->logger);
    }

    /**
     * @return array{publicKey: string, privateKey: string}
     */
    private function storePair(string $name): array
    {
        $pair                                          = TestVapidKeys::pair($name);
        $this->store->values['pwa.vapid_public_key']   = $pair['publicKey'];
        $this->store->secrets['pwa.vapid_private_key'] = $pair['privateKey'];

        return $pair;
    }
}

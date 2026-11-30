<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\Settings;

use Nowo\PwaBundle\Settings\VapidCredentials;
use Nowo\PwaBundle\Tests\Support\TestVapidKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function base64_encode;
use function print_r;
use function rtrim;
use function str_repeat;
use function strtr;

final class VapidCredentialsTest extends TestCase
{
    public function testGeneratedPairIsValid(): void
    {
        $pair  = TestVapidKeys::pair();
        $vapid = new VapidCredentials(' ' . $pair['publicKey'] . "\n", $pair['privateKey'] . ' ', ' mailto:ops@example.com ');

        self::assertTrue($vapid->isValid());
        self::assertNull($vapid->validationError());
        self::assertFalse($vapid->isEmpty());
        self::assertSame($pair['publicKey'], $vapid->publicKey);
        self::assertSame($pair['privateKey'], $vapid->privateKey());
        self::assertSame('mailto:ops@example.com', $vapid->effectiveSubject());
    }

    public function testStandardBase64AndPaddingAreAcceptedLikeMinishlink(): void
    {
        $pair     = TestVapidKeys::pair();
        $standard = static fn (string $key): string => strtr($key, '-_', '+/') . '=';

        self::assertTrue((new VapidCredentials($standard($pair['publicKey']), $standard($pair['privateKey']), 'https://example.com/contact'))->isValid());
    }

    public function testAnyNonEmptySubjectIsAcceptedLikeMinishlinkWithAWarningWhenNotMailtoOrUrl(): void
    {
        $pair = TestVapidKeys::pair();

        $bare = new VapidCredentials($pair['publicKey'], $pair['privateKey'], 'admin@example.com');
        self::assertTrue($bare->isValid());
        self::assertSame('admin@example.com', $bare->effectiveSubject());
        self::assertStringContainsString('neither a mailto: address nor a URL', (string) $bare->subjectWarning());
        self::assertStringNotContainsString($pair['privateKey'], (string) $bare->subjectWarning());

        self::assertNull((new VapidCredentials($pair['publicKey'], $pair['privateKey']))->subjectWarning());
        self::assertNull((new VapidCredentials($pair['publicKey'], $pair['privateKey'], 'mailto:ops@example.com'))->subjectWarning());
        self::assertNull((new VapidCredentials($pair['publicKey'], $pair['privateKey'], 'https://example.com/contact'))->subjectWarning());
    }

    public function testNormalizedKeysAreCanonicalBase64Url(): void
    {
        $pair     = TestVapidKeys::pair();
        $standard = static fn (string $key): string => strtr($key, '-_', '+/') . '=';
        $vapid    = new VapidCredentials($standard($pair['publicKey']), $standard($pair['privateKey']));

        self::assertSame($pair['publicKey'], $vapid->normalizedPublicKey());
        self::assertSame($pair['privateKey'], $vapid->normalizedPrivateKey());
        self::assertSame('', (new VapidCredentials('***', '***'))->normalizedPublicKey());
    }

    public function testEmptySubjectUsesTheDefault(): void
    {
        $pair = TestVapidKeys::pair();

        self::assertSame(VapidCredentials::DEFAULT_SUBJECT, (new VapidCredentials($pair['publicKey'], $pair['privateKey']))->effectiveSubject());
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function invalidProvider(): iterable
    {
        $pair = TestVapidKeys::pair();
        $b64  = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        yield 'no keys' => ['', '', '', 'not configured'];
        yield 'no private key' => [$pair['publicKey'], '', '', 'not configured'];
        yield 'no public key' => ['', $pair['privateKey'], '', 'not configured'];
        yield 'public not base64' => ['not a key!', $pair['privateKey'], '', 'public key is invalid'];
        yield 'public length mod 4 is 1' => ['AAAAA', $pair['privateKey'], '', 'public key is invalid'];
        yield 'public too short' => [$b64("\x04" . str_repeat('a', 10)), $pair['privateKey'], '', 'public key is invalid'];
        yield 'public compressed point' => [$b64("\x02" . str_repeat('a', 64)), $pair['privateKey'], '', 'public key is invalid'];
        yield 'private not base64' => [$pair['publicKey'], 'pr*vate', '', 'private key is invalid'];
        yield 'private wrong length' => [$pair['publicKey'], $b64(str_repeat('k', 31)), '', 'private key is invalid'];
        yield 'public over-padded' => [$pair['publicKey'] . '===', $pair['privateKey'], '', 'public key is invalid'];
        yield 'public padding not canonical' => [$pair['publicKey'] . '==', $pair['privateKey'], '', 'public key is invalid'];
        yield 'public padding inside' => ['BA==' . $pair['publicKey'], $pair['privateKey'], '', 'public key is invalid'];
        yield 'private over-padded' => [$pair['publicKey'], $pair['privateKey'] . '=====', '', 'private key is invalid'];
    }

    #[DataProvider('invalidProvider')]
    public function testInvalidValuesFailClosedWithoutEchoingThem(string $public, string $private, string $subject, string $expected): void
    {
        $vapid = new VapidCredentials($public, $private, $subject);

        self::assertFalse($vapid->isValid());
        $error = (string) $vapid->validationError();
        self::assertStringContainsString($expected, $error);
        if ($private !== '') {
            self::assertStringNotContainsString($private, $error);
        }
    }

    public function testDebugOutputHidesThePrivateKey(): void
    {
        $pair = TestVapidKeys::pair();
        $dump = print_r(new VapidCredentials($pair['publicKey'], $pair['privateKey']), true);

        self::assertStringNotContainsString($pair['privateKey'], $dump);
        self::assertStringContainsString('***', $dump);
        self::assertSame(['publicKey' => '', 'privateKey' => '', 'subject' => ''], (new VapidCredentials('', ''))->__debugInfo());
    }
}

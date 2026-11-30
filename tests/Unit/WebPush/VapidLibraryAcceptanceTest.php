<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\WebPush;

use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Nowo\PwaBundle\Settings\VapidCredentials;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use function base64_decode;
use function rtrim;
use function str_pad;
use function strlen;
use function strtr;

use const STR_PAD_RIGHT;

/**
 * Property-style check (1.18): every VAPID value {@see VapidCredentials} accepts is accepted by minishlink/web-push in
 * its normalized form, and decodes to the same key bytes. Covers padding and alphabet variants of many generated pairs,
 * so a value that passes our validation can never make `new WebPush()` throw (with the key in its stack arguments).
 */
final class VapidLibraryAcceptanceTest extends TestCase
{
    private const PAIRS = 25;

    public function testEveryAcceptedVariantIsAcceptedByTheLibrary(): void
    {
        $accepted = 0;
        $rejected = 0;
        for ($i = 0; $i < self::PAIRS; ++$i) {
            $pair = VAPID::createVapidKeys();
            foreach ($this->variants($pair['publicKey']) as $public) {
                foreach ($this->variants($pair['privateKey']) as $private) {
                    $vapid = new VapidCredentials($public, $private, 'admin@example.com');
                    if (!$vapid->isValid()) {
                        ++$rejected;

                        continue;
                    }
                    ++$accepted;

                    $validated = VAPID::validate(['subject' => $vapid->effectiveSubject(), 'publicKey' => $vapid->normalizedPublicKey(), 'privateKey' => $vapid->normalizedPrivateKey()]);
                    self::assertSame($this->bytes($pair['publicKey']), $validated['publicKey']);
                    self::assertSame($this->bytes($pair['privateKey']), $validated['privateKey']);
                    self::assertInstanceOf(WebPush::class, new WebPush(
                        ['VAPID' => ['subject' => $vapid->effectiveSubject(), 'publicKey' => $vapid->normalizedPublicKey(), 'privateKey' => $vapid->normalizedPrivateKey()]],
                        [],
                        $this->client(),
                        new Psr17Factory(),
                        new Psr17Factory(),
                        null,
                        new NullLogger(),
                    ));
                }
            }
        }

        // Unpadded / canonically padded, URL-safe / standard / trimmed: 5 accepted variants per key.
        self::assertSame(self::PAIRS * 5 * 5, $accepted);
        self::assertSame(self::PAIRS * (8 * 8 - 5 * 5), $rejected);
    }

    /**
     * Padding and alphabet variants of an unpadded base64url key: the first five are valid, the others are not.
     *
     * @return list<string>
     */
    private function variants(string $key): array
    {
        $standard = strtr($key, '-_', '+/');
        $padded   = str_pad($key, strlen($key) + (4 - strlen($key) % 4) % 4, '=', STR_PAD_RIGHT);

        return [
            $key,
            $padded,
            $standard,
            strtr($padded, '-_', '+/'),
            ' ' . $key . "\n",
            $padded . '=',
            $padded . '==',
            $key . '=' . $key,
        ];
    }

    private function bytes(string $base64Url): string
    {
        return (string) base64_decode(strtr(rtrim($base64Url, '='), '-_', '+/'), true);
    }

    private function client(): ClientInterface
    {
        return new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new RuntimeException('No request is sent by this test.');
            }
        };
    }
}

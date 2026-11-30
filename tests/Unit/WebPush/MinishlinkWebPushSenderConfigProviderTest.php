<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Tests\Unit\WebPush;

use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\VapidCredentials;
use Nowo\PwaBundle\Tests\Support\MutablePwaConfigProvider;
use Nowo\PwaBundle\Tests\Support\RecordingLogger;
use Nowo\PwaBundle\Tests\Support\TestVapidKeys;
use Nowo\PwaBundle\WebPush\MinishlinkWebPushSender;
use Nowo\PwaBundle\WebPush\PushSubscriptionData;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function base64_encode;
use function openssl_pkey_get_details;
use function openssl_pkey_new;
use function random_bytes;
use function rtrim;
use function str_pad;
use function strtr;

use const OPENSSL_KEYTYPE_EC;
use const STR_PAD_LEFT;

/**
 * 1.18 (REQ-RUNTIME-004): the sender asks {@see PwaConfigProviderInterface} on every call.
 */
final class MinishlinkWebPushSenderConfigProviderTest extends TestCase
{
    public function testKeyPairChangedInTheProviderSignsTheNextPush(): void
    {
        $first    = TestVapidKeys::pair('first');
        $second   = TestVapidKeys::pair('second');
        $provider = new MutablePwaConfigProvider(vapid: new VapidCredentials($first['publicKey'], $first['privateKey'], 'mailto:ops@example.com'));
        $client   = $this->client();
        $sender   = $this->sender($provider, $client, new RecordingLogger());

        self::assertSame($first['publicKey'], $sender->getPublicKey());
        $sender->send($this->subscription(), '{}');

        $provider->vapid = new VapidCredentials($second['publicKey'], $second['privateKey']);

        self::assertSame($second['publicKey'], $sender->getPublicKey());
        $sender->send($this->subscription(), '{}');

        self::assertCount(2, $client->requests);
        self::assertStringContainsString('k=' . $first['publicKey'], $client->requests[0]->getHeaderLine('Authorization'));
        self::assertStringContainsString('k=' . $second['publicKey'], $client->requests[1]->getHeaderLine('Authorization'));
    }

    public function testBareEmailSubjectStillSignsWithAWarningThatHasNoKey(): void
    {
        $pair     = TestVapidKeys::pair();
        $provider = new MutablePwaConfigProvider(vapid: new VapidCredentials($pair['publicKey'], $pair['privateKey'], 'admin@example.com'));
        $client   = $this->client();
        $logger   = new RecordingLogger();
        $sender   = $this->sender($provider, $client, $logger);

        self::assertTrue($sender->isConfigured());
        self::assertTrue($sender->send($this->subscription(), '{}')->success);

        self::assertCount(1, $client->requests);
        self::assertStringContainsString('k=' . $pair['publicKey'], $client->requests[0]->getHeaderLine('Authorization'));
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertStringContainsString('neither a mailto: address nor a URL', $logger->dump());
        self::assertStringNotContainsString($pair['privateKey'], $logger->dump());
    }

    public function testStandardBase64KeysAreSentNormalized(): void
    {
        $pair     = TestVapidKeys::pair();
        $standard = static fn (string $key): string => strtr($key, '-_', '+/') . '=';
        $provider = new MutablePwaConfigProvider(vapid: new VapidCredentials($standard($pair['publicKey']), $standard($pair['privateKey'])));
        $client   = $this->client();
        $sender   = $this->sender($provider, $client, new RecordingLogger());

        self::assertSame($pair['publicKey'], $sender->getPublicKey());
        $sender->send($this->subscription(), '{}');
        self::assertStringContainsString('k=' . $pair['publicKey'], $client->requests[0]->getHeaderLine('Authorization'));
    }

    public function testInvalidKeyFailsClosedWithALoggedErrorThatNeverContainsTheKey(): void
    {
        $pair     = TestVapidKeys::pair();
        $provider = new MutablePwaConfigProvider(vapid: new VapidCredentials($pair['publicKey'], 'c2hvcnQ'));
        $client   = $this->client();
        $logger   = new RecordingLogger();
        $sender   = $this->sender($provider, $client, $logger);

        self::assertFalse($sender->isConfigured());
        self::assertNull($sender->getPublicKey());

        try {
            $sender->send($this->subscription(), '{}');
            self::fail('An invalid private key must not sign a push.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('private key is invalid', $e->getMessage());
            self::assertStringNotContainsString('c2hvcnQ', $e->getMessage());
        }

        self::assertSame([], $client->requests);
        self::assertCount(1, $logger->records);
        self::assertSame('error', $logger->records[0]['level']);
        self::assertStringNotContainsString('c2hvcnQ', $logger->dump());
        self::assertStringNotContainsString($pair['privateKey'], $logger->dump());
    }

    public function testSecretNeverLoggedOnSuccessfulOrFailedSends(): void
    {
        $pair     = TestVapidKeys::pair();
        $provider = new MutablePwaConfigProvider(vapid: new VapidCredentials($pair['publicKey'], $pair['privateKey']));
        $logger   = new RecordingLogger();
        $sender   = $this->sender($provider, $this->client(new Response(410)), $logger);

        $sender->send($this->subscription(), '{}');
        $provider->vapid = new VapidCredentials($pair['publicKey'], '');
        try {
            $sender->send($this->subscription(), '{}');
        } catch (RuntimeException) {
        }

        self::assertNotSame([], $logger->records);
        self::assertStringNotContainsString($pair['privateKey'], $logger->dump());
    }

    private function sender(MutablePwaConfigProvider $provider, ClientInterface $client, RecordingLogger $logger): MinishlinkWebPushSender
    {
        $factory = new Psr17Factory();

        return new MinishlinkWebPushSender(
            httpClient: $client,
            requestFactory: $factory,
            streamFactory: $factory,
            logger: $logger,
            configProvider: $provider,
        );
    }

    /**
     * @return ClientInterface&object{requests: list<RequestInterface>}
     */
    private function client(?ResponseInterface $response = null): ClientInterface
    {
        return new class($response ?? new Response(201)) implements ClientInterface {
            /** @var list<RequestInterface> */
            public array $requests = [];

            public function __construct(private readonly ResponseInterface $response)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;

                return $this->response;
            }
        };
    }

    private function subscription(): PushSubscriptionData
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        $public = "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        return new PushSubscriptionData('https://fcm.googleapis.com/fcm/send/abc', $this->base64Url($public), $this->base64Url(random_bytes(16)));
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

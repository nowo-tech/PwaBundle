<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\WebPush;

use Http\Discovery\Exception as DiscoveryException;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Nowo\PwaBundle\Settings\FallbackPwaConfigProvider;
use Nowo\PwaBundle\Settings\PwaConfigProviderInterface;
use Nowo\PwaBundle\Settings\VapidCredentials;
use Nowo\PwaBundle\WebPush\Exception\WebPushDependencyException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * Default {@see WebPushSenderInterface} backed by minishlink/web-push (^11, PSR-18/PSR-17 based).
 *
 * Stateless: a client is built per {@see send()} call (no per-request state survives in FrankenPHP workers).
 * PSR services are injected when the host container provides them and auto-discovered otherwise.
 * Every delivery runs with the bundle connect/total deadlines resolved by {@see WebPushHttpClientFactory}
 * (nowo_pwa.web_push.connect_timeout / timeout, REQ-RUNTIME-001).
 *
 * Since 1.18 the VAPID credentials come from {@see PwaConfigProviderInterface}, asked on every call (REQ-RUNTIME-004):
 * a key pair changed in the store signs the next push without a container rebuild. Missing or invalid credentials fail
 * closed: {@see isConfigured()} is false and {@see send()} logs why and throws before any request; the private key is
 * never logged. The string arguments remain for direct construction (they feed a {@see FallbackPwaConfigProvider}).
 */
final readonly class MinishlinkWebPushSender implements WebPushSenderInterface
{
    public const DEFAULT_SUBJECT = VapidCredentials::DEFAULT_SUBJECT;

    private PwaConfigProviderInterface $config;

    /**
     * @param string $publicKey VAPID public key used when no $configProvider is given
     * @param string $privateKey VAPID private key used when no $configProvider is given (secret)
     * @param string $subject VAPID subject used when no $configProvider is given
     * @param PwaConfigProviderInterface|null $configProvider runtime source of the VAPID credentials (1.18)
     */
    public function __construct(
        string $publicKey = '',
        #[SensitiveParameter]
        string $privateKey = '',
        string $subject = '',
        private WebPushEndpointGuard $endpointGuard = new WebPushEndpointGuard(),
        private ?ClientInterface $httpClient = null,
        private ?RequestFactoryInterface $requestFactory = null,
        private ?StreamFactoryInterface $streamFactory = null,
        private WebPushRequirements $requirements = new WebPushRequirements(),
        private ?LoggerInterface $logger = null,
        private WebPushHttpClientFactory $httpClientFactory = new WebPushHttpClientFactory(),
        ?PwaConfigProviderInterface $configProvider = null,
    ) {
        $this->config = $configProvider ?? new FallbackPwaConfigProvider($publicKey, $privateKey, $subject);
    }

    public function isConfigured(): bool
    {
        return $this->config->vapid()->isValid();
    }

    public function getPublicKey(): ?string
    {
        $vapid = $this->config->vapid();

        return $vapid->isValid() ? $vapid->normalizedPublicKey() : null;
    }

    public function send(PushSubscriptionData $subscription, string $payload, array $options = []): WebPushDeliveryReport
    {
        // One read per send: the pair that is validated is the pair that signs.
        $vapid = $this->config->vapid();
        $error = $vapid->validationError();
        if ($error !== null) {
            // Fail closed: no request leaves; the message names the setting, never a key.
            $this->logger?->error('PwaBundle: Web Push not sent. {reason}', ['reason' => $error]);

            throw new RuntimeException($error);
        }
        $subjectWarning = $vapid->subjectWarning();
        if ($subjectWarning !== null) {
            $this->logger?->warning('PwaBundle: {warning}', ['warning' => $subjectWarning]);
        }

        $this->endpointGuard->assertSafeEndpoint($subscription->endpoint);

        $client = $this->createClient($vapid);

        try {
            $report = $client->sendOneNotification(
                Subscription::create([
                    'endpoint'        => $subscription->endpoint,
                    'keys'            => ['p256dh' => $subscription->publicKey, 'auth' => $subscription->authToken],
                    'contentEncoding' => $subscription->contentEncoding,
                ]),
                $payload,
                $options,
            );

            $success  = $report->isSuccess();
            $delivery = new WebPushDeliveryReport(
                $success,
                $report->getResponse()?->getStatusCode(),
                $success ? null : $report->getReason(),
                $report->isSubscriptionExpired(),
            );
            // Release the response inside the try: a lazily streamed body that hit the deadline throws on destruct.
            unset($report);
        } catch (TransportExceptionInterface $e) {
            return new WebPushDeliveryReport(false, null, $e->getMessage(), false);
        }

        return $delivery;
    }

    /**
     * @throws WebPushDependencyException
     */
    private function createClient(VapidCredentials $vapid): WebPush
    {
        $this->requirements->assertLibraryInstalled();

        try {
            return new WebPush(
                [
                    'VAPID' => [
                        'subject' => $vapid->effectiveSubject(),
                        // Canonical base64url: every key VapidCredentials accepts is accepted by the library.
                        'publicKey'  => $vapid->normalizedPublicKey(),
                        'privateKey' => $vapid->normalizedPrivateKey(),
                    ],
                ],
                [],
                $this->httpClientFactory->create($this->httpClient, $this->streamFactory),
                $this->requestFactory,
                $this->streamFactory,
                null,
                $this->logger,
            );
        } catch (DiscoveryException $e) {
            throw new WebPushDependencyException(WebPushRequirements::missingHttpImplementationMessage(), 0, $e);
        }
    }
}

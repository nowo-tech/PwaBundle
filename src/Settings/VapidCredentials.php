<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Settings;

use SensitiveParameter;

use function base64_decode;
use function filter_var;
use function preg_match;
use function rtrim;
use function str_pad;
use function str_starts_with;
use function strlen;
use function strtr;
use function trim;

use const FILTER_VALIDATE_URL;
use const STR_PAD_RIGHT;

/**
 * VAPID key pair and subject served by {@see PwaConfigProviderInterface::vapid()} (1.18).
 *
 * The private key is a secret: it is never part of {@see self::validationError()} messages, of `var_dump()` /
 * `print_r()` output ({@see self::__debugInfo()}) or of stack traces (`#[SensitiveParameter]`). Validation mirrors what
 * minishlink/web-push accepts (URL-safe or standard base64, with or without padding; subject `mailto:` or a URL), so a
 * key pair that signed pushes before 1.18 is still valid.
 */
final readonly class VapidCredentials
{
    /** Subject sent when none is configured (unchanged since 1.11). */
    public const DEFAULT_SUBJECT = 'mailto:webmaster@localhost';

    /** Uncompressed P-256 public key: 0x04 followed by the X and Y coordinates. */
    private const PUBLIC_KEY_BYTES = 65;

    /** P-256 private scalar. */
    private const PRIVATE_KEY_BYTES = 32;

    public string $publicKey;

    private string $privateKey;

    public string $subject;

    /**
     * @param string $publicKey URL-safe base64 public key (trimmed)
     * @param string $privateKey URL-safe base64 private key (trimmed; secret)
     * @param string $subject `mailto:` or URL contact (trimmed; empty: {@see self::DEFAULT_SUBJECT})
     */
    public function __construct(string $publicKey, #[SensitiveParameter] string $privateKey, string $subject = '')
    {
        $this->publicKey  = trim($publicKey);
        $this->privateKey = trim($privateKey);
        $this->subject    = trim($subject);
    }

    /**
     * No key pair at all (both keys empty, or one of them).
     */
    public function isEmpty(): bool
    {
        return $this->publicKey === '' || $this->privateKey === '';
    }

    /**
     * The private key (secret: never log it).
     */
    public function privateKey(): string
    {
        return $this->privateKey;
    }

    /**
     * The subject sent to push services: the configured one, else {@see self::DEFAULT_SUBJECT}.
     */
    public function effectiveSubject(): string
    {
        return $this->subject !== '' ? $this->subject : self::DEFAULT_SUBJECT;
    }

    /**
     * Null when the credentials can sign a push; otherwise why not. The message names the setting, never its value.
     */
    public function validationError(): ?string
    {
        if ($this->isEmpty()) {
            return 'Web Push VAPID keys are not configured (nowo_pwa.web_push.vapid.public_key / private_key).';
        }
        $public = $this->decode($this->publicKey);
        if ($public === null || strlen($public) !== self::PUBLIC_KEY_BYTES || $public[0] !== "\x04") {
            return 'Web Push VAPID public key is invalid (expected a base64url uncompressed P-256 key of 65 bytes).';
        }
        $private = $this->decode($this->privateKey);
        if ($private === null || strlen($private) !== self::PRIVATE_KEY_BYTES) {
            return 'Web Push VAPID private key is invalid (expected a base64url P-256 key of 32 bytes).';
        }
        if ($this->subject !== '' && !str_starts_with($this->subject, 'mailto:') && filter_var($this->subject, FILTER_VALIDATE_URL) === false) {
            return 'Web Push VAPID subject is invalid (expected a mailto: address or a URL).';
        }

        return null;
    }

    /**
     * True when {@see self::validationError()} is null.
     */
    public function isValid(): bool
    {
        return $this->validationError() === null;
    }

    /**
     * Debug output without the private key.
     *
     * @return array{publicKey: string, privateKey: string, subject: string}
     */
    public function __debugInfo(): array
    {
        return [
            'publicKey'  => $this->publicKey,
            'privateKey' => $this->privateKey === '' ? '' : '***',
            'subject'    => $this->subject,
        ];
    }

    /** Strict base64 / base64url decode, padding optional; null when the value is not base64. */
    private function decode(string $value): ?string
    {
        $value = strtr(rtrim($value, '='), '-_', '+/');
        if (preg_match('#^[A-Za-z0-9+/]+$#', $value) !== 1 || strlen($value) % 4 === 1) {
            return null;
        }
        $length = strlen($value);

        // Strict mode on the padded alphabet-checked value; a false result fails the length checks of the caller.
        return (string) base64_decode(str_pad($value, $length + (4 - $length % 4) % 4, '=', STR_PAD_RIGHT), true);
    }
}

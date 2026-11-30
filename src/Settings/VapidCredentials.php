<?php

declare(strict_types=1);

namespace Nowo\PwaBundle\Settings;

use SensitiveParameter;

use function base64_decode;
use function base64_encode;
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
 * `print_r()` output ({@see self::__debugInfo()}) or of stack traces (`#[SensitiveParameter]`). Keys are accepted in
 * URL-safe or standard base64, without padding or with canonical padding, and are handed to minishlink/web-push in
 * canonical unpadded base64url ({@see self::normalizedPublicKey()} / {@see self::normalizedPrivateKey()}), so every key
 * accepted here is accepted by the library. Any non-empty subject is accepted, as minishlink/web-push does;
 * {@see self::subjectWarning()} flags one that is neither `mailto:` nor a URL.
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
        if (strlen($public) !== self::PUBLIC_KEY_BYTES || $public[0] !== "\x04") {
            return 'Web Push VAPID public key is invalid (expected a base64url uncompressed P-256 key of 65 bytes).';
        }
        if (strlen($this->decode($this->privateKey)) !== self::PRIVATE_KEY_BYTES) {
            return 'Web Push VAPID private key is invalid (expected a base64url P-256 key of 32 bytes).';
        }

        return null;
    }

    /**
     * Null when the subject is empty (default used), a `mailto:` address or a URL; otherwise a warning (push services
     * may reject such a contact, but minishlink/web-push signs with any non-empty subject, as before 1.18). Never
     * contains a key.
     */
    public function subjectWarning(): ?string
    {
        if ($this->subject === '' || str_starts_with($this->subject, 'mailto:') || filter_var($this->subject, FILTER_VALIDATE_URL) !== false) {
            return null;
        }

        return 'Web Push VAPID subject is neither a mailto: address nor a URL; push services may reject it (nowo_pwa.web_push.vapid.subject).';
    }

    /**
     * The public key in canonical unpadded base64url ('' when it does not decode). Use it only when valid.
     */
    public function normalizedPublicKey(): string
    {
        return $this->encode($this->decode($this->publicKey));
    }

    /**
     * The private key in canonical unpadded base64url ('' when it does not decode; secret: never log it).
     */
    public function normalizedPrivateKey(): string
    {
        return $this->encode($this->decode($this->privateKey));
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

    /**
     * Strict base64 / base64url decode: alphabet `A-Z a-z 0-9 + / - _`, no padding or canonical padding (total length a
     * multiple of 4, at most two `=`). '' when the value is not such base64 (fails the caller's length checks).
     */
    private function decode(string $value): string
    {
        if (preg_match('#^[A-Za-z0-9+/_-]+(={0,2})$#', $value, $match) !== 1) {
            return '';
        }
        $length = strlen($value);
        if ($match[1] !== '' ? $length % 4 !== 0 : $length % 4 === 1) {
            return '';
        }
        $value = strtr(rtrim($value, '='), '-_', '+/');

        return (string) base64_decode(str_pad($value, strlen($value) + (4 - strlen($value) % 4) % 4, '=', STR_PAD_RIGHT), true);
    }

    /** Canonical unpadded base64url. */
    private function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}

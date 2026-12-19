<?php

declare(strict_types=1);

namespace PHPCensor\Security;

use PHPCensor\Common\Exception\RuntimeException;

use function base64_decode;
use function base64_encode;
use function getenv;
use function is_string;
use function random_bytes;
use function sodium_crypto_secretbox;
use function sodium_crypto_secretbox_open;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * Encrypts secret values at rest with a key kept outside the database (SECRETS_KEY environment variable).
 */
final readonly class SecretCipher
{
    public const string PREFIX = 'enc:v1:';
    public const string KEY_ENV = 'SECRETS_KEY';

    public function __construct(private ?string $key)
    {
        if (null !== $key && \SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== strlen($key)) {
            throw new RuntimeException('SECRETS_KEY must be a base64 encoded 32 byte key.');
        }
    }

    public static function fromEnvironment(): self
    {
        $encoded = getenv(self::KEY_ENV);

        if (!is_string($encoded) || '' === trim($encoded)) {
            return new self(null);
        }

        $key = base64_decode(trim($encoded), true);

        if (false === $key) {
            throw new RuntimeException('SECRETS_KEY must be a base64 encoded 32 byte key.');
        }

        return new self($key);
    }

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(\SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    public function hasKey(): bool
    {
        return null !== $this->key;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public function encrypt(string $value): string
    {
        if (null === $this->key || self::isEncrypted($value)) {
            return $value;
        }

        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $this->key));
    }

    public function decrypt(string $value): string
    {
        if (!self::isEncrypted($value)) {
            return $value;
        }

        if (null === $this->key) {
            throw new RuntimeException('The secret is encrypted but SECRETS_KEY is not set.');
        }

        $payload = base64_decode(substr($value, strlen(self::PREFIX)), true);

        if (false === $payload || strlen($payload) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('The encrypted secret is corrupted.');
        }

        $plain = sodium_crypto_secretbox_open(
            substr($payload, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($payload, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key
        );

        if (false === $plain) {
            throw new RuntimeException('The secret cannot be decrypted with the current SECRETS_KEY.');
        }

        return $plain;
    }
}

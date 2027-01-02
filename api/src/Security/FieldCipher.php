<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts one field before it reaches the database: a phone number, a guest's message. Someone
 * who gets hold of the database or of a dump, without DATA_ENCRYPTION_KEY, reads nothing of it.
 *
 * XChaCha20-Poly1305 (libsodium): a fresh nonce each time, and a value altered in the database is
 * refused instead of being read wrong. The prefix tells an encrypted value from one written
 * before this class existed: both are read, app:privacy:encrypt converts the old ones.
 *
 * Losing the key loses the fields: keep a copy outside the host (docs/deploiement.md).
 */
#[Autoconfigure(public: true)]
final readonly class FieldCipher
{
    public const string PREFIX = 'enc1:';
    public const int MIN_KEY_LENGTH = 32;

    public function __construct(
        #[Autowire(env: 'DATA_ENCRYPTION_KEY')]
        #[\SensitiveParameter]
        private string $secret,
    ) {
    }

    public function isReady(): bool
    {
        return \strlen(trim($this->secret)) >= self::MIN_KEY_LENGTH;
    }

    public function encrypt(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return self::PREFIX.base64_encode(
            $nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, self::PREFIX, $nonce, $this->key()),
        );
    }

    /** @throws \RuntimeException when the key is missing or is not the one that encrypted the value */
    public function decrypt(#[\SensitiveParameter] string $stored): string
    {
        if (!self::isEncrypted($stored)) {
            return $stored;
        }

        $length = \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $bytes = base64_decode(substr($stored, \strlen(self::PREFIX)), true);
        $plain = false !== $bytes && \strlen($bytes) > $length
            ? sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($bytes, $length), self::PREFIX, substr($bytes, 0, $length), $this->key())
            : false;

        // Never the value itself in the message: it would end up in the logs.
        return false !== $plain
            ? $plain
            : throw new \RuntimeException('Champ chiffré illisible : DATA_ENCRYPTION_KEY n\'est pas la clé qui l\'a écrit.');
    }

    public static function isEncrypted(string $stored): bool
    {
        return str_starts_with($stored, self::PREFIX);
    }

    private function key(): string
    {
        if (!$this->isReady()) {
            throw new \RuntimeException(\sprintf('DATA_ENCRYPTION_KEY est absente ou trop courte (%d caractères au moins).', self::MIN_KEY_LENGTH));
        }

        // Any long random text is a valid secret: hashed to the 32 bytes the cipher expects.
        return sodium_crypto_generichash(trim($this->secret), '', \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES);
    }
}

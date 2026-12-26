<?php

declare(strict_types=1);

namespace App\Security;

/**
 * A key for a link sent by email: a few bytes, signed. Nothing to store, and nothing to guess:
 * without the server's secret, a key for something else cannot be built. The purpose keeps a
 * key made for one kind of link from opening another.
 *
 *   base64url(bytes) . "." . base64url(HMAC-SHA256(purpose . bytes), first 24 bytes)
 */
final class SignedKey
{
    private const int SIGNATURE_BYTES = 24;

    public static function pack(string $purpose, string $bytes, string $secret): string
    {
        return self::encode($bytes).'.'.self::encode(self::sign($purpose, $bytes, $secret));
    }

    /** The bytes, or null for a key the site did not sign. */
    public static function unpack(string $purpose, string $key, string $secret): ?string
    {
        $parts = explode('.', $key);

        if (2 !== \count($parts)) {
            return null;
        }

        $bytes = self::decode($parts[0]);
        $signature = self::decode($parts[1]);

        if (null === $bytes || null === $signature || !hash_equals(self::sign($purpose, $bytes, $secret), $signature)) {
            return null;
        }

        return $bytes;
    }

    private static function sign(string $purpose, string $bytes, string $secret): string
    {
        return substr(hash_hmac('sha256', $purpose.$bytes, $secret, true), 0, self::SIGNATURE_BYTES);
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $text): ?string
    {
        if ('' === $text || 1 !== preg_match('/^[A-Za-z0-9_-]+$/', $text)) {
            return null;
        }

        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return false === $bytes ? null : $bytes;
    }
}

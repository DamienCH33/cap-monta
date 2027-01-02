<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Security\FieldCipher;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDbalType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * A text column encrypted in the database and plain in the entities: nothing else changes in the
 * code. Such a column cannot be searched nor sorted in SQL.
 *
 * Doctrine creates its types itself, without the container: Kernel::boot() hands the cipher over.
 */
#[AsDbalType(self::NAME)]
final class EncryptedTextType extends Type
{
    public const string NAME = 'encrypted_text';

    /** @var (\Closure(): FieldCipher)|null */
    private static ?\Closure $cipher = null;

    /** @param \Closure(): FieldCipher $cipher called on first use: no key needed to build the image */
    public static function useCipher(\Closure $cipher): void
    {
        self::$cipher = $cipher;
    }

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getClobTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(#[\SensitiveParameter] mixed $value, AbstractPlatform $platform): ?string
    {
        return \is_string($value) && '' !== $value ? self::cipher()->encrypt($value) : (null === $value ? null : '');
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return \is_string($value) ? self::cipher()->decrypt($value) : null;
    }

    private static function cipher(): FieldCipher
    {
        return null !== self::$cipher ? (self::$cipher)() : throw new \LogicException('The kernel has not booted: no cipher for encrypted columns.');
    }
}

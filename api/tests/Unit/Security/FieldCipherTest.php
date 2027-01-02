<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\FieldCipher;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FieldCipherTest extends TestCase
{
    private const string KEY = 'une-cle-assez-longue-pour-ce-test-0123';

    public function testWhatIsStoredCannotBeReadAndComesBackIntact(): void
    {
        $cipher = new FieldCipher(self::KEY);
        $stored = $cipher->encrypt('06 12 34 56 78 — à bientôt 🌊');

        self::assertStringStartsWith('enc1:', $stored);
        self::assertStringNotContainsString('06 12', (string) base64_decode(substr($stored, 5), true));
        self::assertSame('06 12 34 56 78 — à bientôt 🌊', $cipher->decrypt($stored));
        self::assertNotSame($stored, $cipher->encrypt('06 12 34 56 78 — à bientôt 🌊'), 'two equal phones must not look equal');
    }

    /** Rows written before the encryption existed, until app:privacy:encrypt converts them. */
    public function testAValueStillInClearIsReadAsItIs(): void
    {
        self::assertSame('06 12 34 56 78', new FieldCipher('')->decrypt('06 12 34 56 78'));
    }

    public function testAnotherKeyOrAnAlteredValueIsRefused(): void
    {
        $stored = new FieldCipher(self::KEY)->encrypt('06 12 34 56 78');
        $altered = substr($stored, 0, 40).('A' === $stored[40] ? 'B' : 'A').substr($stored, 41);

        foreach ([[str_repeat('x', 40), $stored], [self::KEY, $altered], [self::KEY, 'enc1:pas-du-base64']] as [$key, $value]) {
            try {
                new FieldCipher($key)->decrypt($value);
                self::fail('Should have been refused.');
            } catch (\RuntimeException $e) {
                self::assertStringNotContainsString($value, $e->getMessage());
            }
        }
    }

    #[TestWith([''])]
    #[TestWith(['trop-courte'])]
    public function testNothingIsWrittenWithoutARealKey(string $key): void
    {
        $cipher = new FieldCipher($key);
        self::assertFalse($cipher->isReady());

        $this->expectException(\RuntimeException::class);
        $cipher->encrypt('06 12 34 56 78');
    }
}

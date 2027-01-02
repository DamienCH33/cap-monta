<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\BookingRequest;
use App\Entity\ListingImport;
use App\Entity\User;
use App\Factory\BookingRequestFactory;
use App\Factory\UserFactory;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class EncryptPersonalDataCommandTest extends DatabaseTestCase
{
    public function testAPhoneAndAMessageAreNeverReadableInTheDatabase(): void
    {
        $owner = UserFactory::createOne();
        $owner->setPhone('06 11 22 33 44');
        $request = BookingRequestFactory::createOne();
        $request->setGuestPhone('07 55 66 77 88')->setMessage('Nous viendrons avec notre chien.');
        $this->em()->persist(new ListingImport($owner, 'Mobil-home aux Pins, appelez le 06 11 22 33 44', new \DateTimeImmutable()));
        $this->em()->flush();

        foreach (['SELECT phone FROM "user" WHERE phone IS NOT NULL', 'SELECT guest_phone FROM booking_request', 'SELECT message FROM booking_request', 'SELECT source_text FROM listing_import'] as $sql) {
            self::assertStringStartsWith('enc1:', (string) $this->db()->fetchOne($sql), $sql);
        }

        $this->em()->clear();
        $read = $this->em()->find(BookingRequest::class, $request->getId());
        self::assertSame('07 55 66 77 88', $read?->getGuestPhone());
        self::assertSame('Nous viendrons avec notre chien.', $read->getMessage());
        self::assertSame('06 11 22 33 44', $this->em()->find(User::class, $owner->getId())?->getPhone());
    }

    public function testWhatWasWrittenInClearIsEncryptedOnce(): void
    {
        $owner = UserFactory::createOne();
        $request = BookingRequestFactory::createOne();
        $this->db()->executeStatement('UPDATE "user" SET phone = ? WHERE id = ?', ['06 11 22 33 44', $owner->getId()->toRfc4122()]);
        $this->db()->executeStatement('UPDATE booking_request SET guest_phone = ?, message = ?, owner_message = ? WHERE id = ?', ['07 55 66 77 88', 'Bonjour', 'À bientôt', $request->getId()->toRfc4122()]);
        $this->em()->clear();

        // Still readable while in clear: the site keeps working before the first pass.
        self::assertSame('06 11 22 33 44', $this->em()->find(User::class, $owner->getId())?->getPhone());
        $this->em()->clear();

        $tester = new CommandTester(new Application(self::$kernel)->find('app:privacy:encrypt'));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('4 champ(s) chiffré(s)', $tester->getDisplay());

        $row = $this->db()->fetchAssociative('SELECT guest_phone, message, owner_message FROM booking_request WHERE id = ?', [$request->getId()->toRfc4122()]) ?: [];
        foreach ($row as $column => $value) {
            self::assertStringStartsWith('enc1:', (string) $value, $column);
        }

        $read = $this->em()->find(BookingRequest::class, $request->getId());
        self::assertSame('07 55 66 77 88', $read?->getGuestPhone());
        self::assertSame('Bonjour', $read->getMessage());
        self::assertSame('À bientôt', $read->getOwnerMessage());

        $tester->execute([]);
        self::assertStringContainsString('0 champ(s) chiffré(s)', $tester->getDisplay(), 'a second pass must not encrypt twice');
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function db(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}

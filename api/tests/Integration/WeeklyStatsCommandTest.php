<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\AccommodationStatus;
use App\Enum\BookingRequestStatus;
use App\Enum\HeardFrom;
use App\Factory\AccommodationFactory;
use App\Factory\BookingRequestFactory;
use App\Factory\UserFactory;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

final class WeeklyStatsCommandTest extends DatabaseTestCase
{
    use ClockSensitiveTrait;
    use MailerAssertionsTrait;

    public function testMondayMorningTheEditorGetsTheFiguresSinceTheOpening(): void
    {
        $this->siteWithHistory();
        self::mockTime(new \DateTimeImmutable('monday next week 08:20'));

        $display = $this->runConsole('app:stats:weekly');

        self::assertStringContainsString('Bilan de la semaine envoyé.', $display);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage(0);
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailAddressContains($mail, 'To', 'moderation@example.com');
        self::assertSame('Bilan de la semaine : 2 demandes, 1 nouveau propriétaire — Cap Monta', $mail->getSubject());

        $text = (string) $mail->getTextBody();
        foreach ([
            'Cette semaine : 2',
            'Depuis le lancement : 3',
            'En attente : 1',
            'Acceptées : 1',
            'Expirées : 1',
            'Comptes confirmés : 2',
            'Avec une annonce : 1',
            'Groupe Facebook : 1',
            'sans réponse : 1',
            'En ligne : 1',
            'En brouillon : 1',
            '- en-ligne, proprio@example.com (jamais confirmé)',
            'Aucun vacancier en attente.',
            'SEMAINE PAR SEMAINE',
        ] as $line) {
            self::assertStringContainsString($line, $text);
        }
        // The request of a month ago is in the history, in its own week.
        self::assertMatchesRegularExpression('/- semaine du \d\d\/\d\d\/\d{4} : 1 demande, 0 compte confirmé, 0 logement créé/', $text);
        // Counts, never a guest.
        self::assertStringNotContainsString('guest@example.com', $text);
        // The figures become tables in the HTML version.
        self::assertEmailHtmlBodyContains($mail, 'Depuis le lancement');
    }

    public function testOtherwiseItWaitsForMondayUnlessAskedNow(): void
    {
        $this->siteWithHistory();
        self::mockTime(new \DateTimeImmutable('tuesday next week 08:20'));

        self::assertStringContainsString('Pas de bilan maintenant', $this->runConsole('app:stats:weekly'));
        self::assertEmailCount(0);

        self::mockTime(new \DateTimeImmutable('monday next week 09:20'));
        $this->runConsole('app:stats:weekly');
        self::assertEmailCount(0);

        $this->runConsole('app:stats:weekly', ['--now' => true]);
        self::assertEmailCount(1);
    }

    public function testTheSameReportCanBeReadInTheTerminal(): void
    {
        $this->siteWithHistory();

        $display = $this->runConsole('app:stats');

        self::assertStringContainsString('Depuis le lancement : 3', $display);
        self::assertEmailCount(0);
    }

    private function siteWithHistory(): void
    {
        $owner = UserFactory::createOne(['email' => 'proprio@example.com', 'heardFrom' => HeardFrom::FacebookGroup]);
        UserFactory::createOne(['email' => 'autre@example.com']);
        $online = AccommodationFactory::createOne(['slug' => 'en-ligne', 'owner' => $owner]);
        AccommodationFactory::createOne(['slug' => 'brouillon', 'owner' => $owner, 'status' => AccommodationStatus::Draft]);

        BookingRequestFactory::createOne(['accommodation' => $online, 'guestEmail' => 'guest@example.com']);
        BookingRequestFactory::createOne(['accommodation' => $online, 'status' => BookingRequestStatus::Accepted]);
        $old = BookingRequestFactory::createOne(['accommodation' => $online, 'status' => BookingRequestStatus::Expired]);

        $db = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $db);
        // Both owners confirmed their address; the second one long ago.
        $db->executeStatement('UPDATE "user" SET email_verified_at = created_at');
        $db->executeStatement("UPDATE \"user\" SET created_at = created_at - interval '40 days', email_verified_at = email_verified_at - interval '40 days' WHERE email = 'autre@example.com'");
        $db->executeStatement("UPDATE booking_request SET created_at = created_at - interval '30 days' WHERE id = ?", [$old->getId()->toRfc4122()]);
        // An answer after six hours.
        $db->executeStatement("UPDATE booking_request SET responded_at = created_at + interval '6 hours' WHERE status = 'accepted'");
    }

    /**
     * @param array<string, mixed> $input
     */
    private function runConsole(string $command, array $input = []): string
    {
        $tester = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find($command));
        self::assertSame(0, $tester->execute($input));

        return (string) preg_replace('/[ \t]+/', ' ', $tester->getDisplay());
    }
}

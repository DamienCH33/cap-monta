<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Accommodation;
use App\Entity\BookingRequest;
use App\Enum\AccommodationStatus;
use App\Enum\AccommodationType;
use App\Enum\BookingRequestStatus;
use App\Enum\HeardFrom;
use App\Factory\AccommodationFactory;
use App\Factory\BookingRequestFactory;
use App\Factory\UserFactory;
use App\Service\Booking\BookingDesk;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Object\Instantiator;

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

    public function testTheEditorSeesWhatBecameOfEachRequestAndWhoDidNotAnswer(): void
    {
        $marie = UserFactory::createOne(['email' => 'marie@example.com', 'displayName' => 'Marie']);
        $paul = UserFactory::createOne(['email' => 'paul@example.com', 'displayName' => "Paul\n- Faux"]);
        $bungalow = AccommodationFactory::createOne(['owner' => $marie, 'type' => AccommodationType::Bungalow]);
        $mobilHome = AccommodationFactory::createOne(['owner' => $paul, 'type' => AccommodationType::MobileHome]);
        $now = new \DateTimeImmutable('2027-01-04 08:20');
        $request = static function (Accommodation $listing, BookingRequestStatus $status, string $from, string $to, string $sent, ?string $answered = null, ?string $message = null): void {
            BookingRequestFactory::new()->instantiateWith(Instantiator::withConstructor()->alwaysForce())->create([
                'accommodation' => $listing, 'status' => $status, 'guestName' => 'Jeanne Martin', 'guestEmail' => 'guest@example.com',
                'startDate' => new \DateTimeImmutable($from), 'endDate' => new \DateTimeImmutable($to),
                'createdAt' => new \DateTimeImmutable($sent), 'expiresAt' => new \DateTimeImmutable($sent)->modify(BookingRequest::RESPONSE_DELAY),
                'respondedAt' => null === $answered ? null : new \DateTimeImmutable($answered), 'ownerMessage' => $message,
            ]);
        };
        $request($bungalow, BookingRequestStatus::Accepted, '2027-05-01', '2027-05-08', '2026-12-30 10:00', '2026-12-30 15:10', 'Bienvenue');
        $request($bungalow, BookingRequestStatus::Declined, '2027-05-03', '2027-05-06', '2026-12-30 11:00', '2026-12-30 15:10', BookingDesk::DATES_TAKEN_MESSAGE);
        $request($mobilHome, BookingRequestStatus::Declined, '2027-04-28', '2027-05-05', '2026-12-31 10:00', '2027-01-01 16:00');
        $request($mobilHome, BookingRequestStatus::Pending, '2027-06-11', '2027-06-21', '2027-01-03 17:12');
        $request($mobilHome, BookingRequestStatus::Cancelled, '2027-07-01', '2027-07-08', '2027-01-02 10:00');
        // Sent before the last report, expired since: this one says how it ended.
        $request($mobilHome, BookingRequestStatus::Expired, '2027-12-28', '2028-01-04', '2026-12-27 09:00');
        // Over before the last report: already told, but still counted for the owners to chase.
        $request($mobilHome, BookingRequestStatus::Expired, '2027-08-02', '2027-08-09', '2026-12-01 09:00');
        $request($bungalow, BookingRequestStatus::Expired, '2027-08-02', '2027-08-09', '2026-09-01 09:00');
        self::mockTime($now);

        $text = $this->runConsole('app:stats');

        $bungalowTitle = $bungalow->title();
        $mobilHomeTitle = $mobilHome->title();
        self::assertStringContainsString(<<<TXT
            DEMANDES DE LA SEMAINE
            Reçues ou terminées ces 7 derniers jours, par propriétaire.
            - {$bungalowTitle}, 1er au 8 mai 2027, Marie : acceptée en 5 h
            - {$bungalowTitle}, 3 au 6 mai 2027, Marie : refusée automatiquement, dates données à un autre voyageur
            - {$mobilHomeTitle}, 28 avril au 5 mai 2027, Paul - Faux : refusée en 30 h
            - {$mobilHomeTitle}, 11 au 21 juin 2027, Paul - Faux : en attente jusqu’au mercredi 6 janvier à 17h12
            - {$mobilHomeTitle}, 1er au 8 juillet 2027, Paul - Faux : annulée
            - {$mobilHomeTitle}, 28 décembre 2027 au 4 janvier 2028, Paul - Faux : délai dépassé, sans réponse

            PROPRIÉTAIRES À RELANCER
            Ont laissé passer le délai d'une demande ces 3 derniers mois.
            - Paul - Faux (paul@example.com) : 2 sans réponse sur 3

            PROPRIÉTAIRES
            TXT, $text);
        // The site promises guests that only the owner knows who they are.
        self::assertStringNotContainsString('Jeanne', $text);
        self::assertStringNotContainsString('guest@example.com', $text);
    }

    public function testWithoutAnyRequestTheListsAreLeftOut(): void
    {
        $text = $this->runConsole('app:stats');

        self::assertStringNotContainsString('DEMANDES DE LA SEMAINE', $text);
        self::assertStringNotContainsString('À RELANCER', $text);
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

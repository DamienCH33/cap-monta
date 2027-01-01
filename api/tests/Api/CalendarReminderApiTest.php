<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Accommodation;
use App\Entity\User;
use App\Enum\AccommodationStatus;
use App\Factory\AccommodationFactory;
use App\Factory\PricePeriodFactory;
use App\Tests\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/** « Votre calendrier est-il à jour ? »: the monthly email, and what its links do. */
final class CalendarReminderApiTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime('2027-03-01 11:00:00');
    }

    public function testTheOwnerConfirmsInOneClickWithoutLoggingIn(): void
    {
        $owner = $this->owner('alice@example.com');
        $home = $this->listing($owner, 'pins', '2027-01-15');
        $this->listing($owner, 'brouillon', null, AccommodationStatus::Draft);

        $mail = $this->onlyMail($this->remind());
        self::assertEmailAddressContains($mail, 'To', 'alice@example.com');
        self::assertSame('Votre calendrier est-il à jour ? — Cap Monta', $mail->getSubject());
        $text = (string) $mail->getTextBody();
        self::assertSame(1, substr_count($text, "\n- "), 'The draft is not listed.');
        self::assertMatchesRegularExpression('#/mon-espace/logements/pins/calendrier$#m', $text);
        self::assertStringContainsString('Rien n’a changé', (string) $mail->getHtmlBody());

        // Opening the address (a mail scanner does) changes nothing: only POST answers.
        $key = self::keyIn($mail);
        $this->client->request('GET', '/api/calendar-reminders/'.$key.'/confirm');
        self::assertResponseStatusCodeSame(405);
        self::assertFalse($this->isUpToDate($home));

        $this->post($key, 'confirm');
        self::assertResponseIsSuccessful();
        /** @var array{listings: list<array{slug: string, title: string}>} $body */
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['pins'], array_column($body['listings'], 'slug'));
        self::assertTrue($this->isUpToDate($home));
    }

    public function testOneEmailAMonthAtMostWhateverTheNumberOfListings(): void
    {
        $owner = $this->owner('alice@example.com');
        $this->listing($owner, 'pins', '2027-01-15');
        $this->listing($owner, 'dune', null);
        $this->listing($this->owner('bob@example.com'), 'a-jour', '2027-02-20');

        $mail = $this->onlyMail($this->remind());
        self::assertMatchesRegularExpression('#/mon-espace$#m', (string) $mail->getTextBody());
        self::assertSame(2, substr_count((string) $mail->getTextBody(), "\n- "));

        // The hourly job, then three weeks later: nothing for Alice; Bob's calendar expired.
        self::assertSame([], $this->remind());
        static::mockTime('2027-03-24 11:00:00');
        self::assertEmailAddressContains($this->onlyMail($this->remind()), 'To', 'bob@example.com');

        static::mockTime('2027-04-02 11:00:00');
        self::assertEmailAddressContains($this->onlyMail($this->remind()), 'To', 'alice@example.com');
    }

    public function testAnOnlineListingWithoutAnUpcomingRateIsRemindedThreeDaysAfterItsCreation(): void
    {
        $this->listing($this->owner('alice@example.com'), 'pins', '2027-02-27', priced: false, created: '2027-02-27 11:00:00');
        $this->listing($this->owner('bob@example.com'), 'dune', '2027-02-27', AccommodationStatus::Draft, priced: false);

        self::assertSame([], $this->remind(), 'Two days: she may still be filling it in.');

        static::mockTime('2027-03-02 12:00:00');
        $mail = $this->onlyMail($this->remind());
        self::assertEmailAddressContains($mail, 'To', 'alice@example.com');
        self::assertSame('Ajoutez vos tarifs — Cap Monta', $mail->getSubject());
        $text = (string) $mail->getTextBody();
        self::assertMatchesRegularExpression('#/mon-espace/logements/pins/tarifs$#m', $text);
        self::assertStringNotContainsString('Calendrier à jour', $text, 'Her calendar is fine: nothing to confirm.');
        self::assertStringContainsString('Ajouter mes tarifs', (string) $mail->getHtmlBody());
        self::assertSame([], $this->remind(), 'Once a month at most.');

        // The link stops both reminders.
        $this->post(1 === preg_match('#/calendrier-a-jour/([^/\s]+)/arreter$#m', $text, $matches) ? $matches[1] : self::fail('No link to stop.'), 'stop');
        self::assertResponseStatusCodeSame(204);
        static::mockTime('2027-05-02 12:00:00');
        self::assertSame([], $this->remind());
    }

    public function testTheCalendarAndTheRatesShareOneEmail(): void
    {
        $owner = $this->owner('alice@example.com');
        $this->listing($owner, 'pins', '2027-01-15');
        $this->listing($owner, 'dune', '2027-02-20', priced: false);

        $mail = $this->onlyMail($this->remind());

        self::assertSame('Votre calendrier et vos tarifs — Cap Monta', $mail->getSubject());
        $text = (string) $mail->getTextBody();
        self::assertMatchesRegularExpression('#/mon-espace/logements/pins/calendrier$#m', $text);
        self::assertMatchesRegularExpression('#/mon-espace/logements/dune/tarifs$#m', $text);
        self::assertSame(2, substr_count($text, "\n- "));
    }

    public function testNothingLeavesAtNight(): void
    {
        $this->listing($this->owner('alice@example.com'), 'pins', '2027-01-15');

        static::mockTime('2027-03-01 03:00:00');
        self::assertSame([], $this->remind());
        static::mockTime('2027-03-01 10:17:00');
        self::assertCount(1, $this->remind());
    }

    public function testStoppingWorksFromAnyReminderAndForGood(): void
    {
        $this->listing($this->owner('alice@example.com'), 'pins', '2027-01-15');
        $key = self::keyIn($this->onlyMail($this->remind()));

        // Months later, the old email no longer vouches for a calendar, but it still stops.
        static::mockTime('2027-06-01 11:00:00');
        $this->post($key, 'confirm');
        self::assertResponseStatusCodeSame(404);
        $this->post($key, 'stop');
        self::assertResponseStatusCodeSame(204);

        self::assertSame([], $this->remind());
    }

    public function testAForgedOrBrokenKeyDoesNothing(): void
    {
        $this->listing($this->owner('alice@example.com'), 'pins', '2027-01-15');
        $this->listing($this->owner('bob@example.com'), 'dune', '2027-01-15');
        [$first, $second] = array_map(self::keyIn(...), $this->remind());

        // Alice's id with Bob's signature, and nonsense.
        $forged = explode('.', $first)[0].'.'.explode('.', $second)[1];
        foreach ([$forged, 'nimporte.quoi', 'x'] as $key) {
            $this->post($key, 'confirm');
            self::assertResponseStatusCodeSame(404);
            $this->post($key, 'stop');
            self::assertResponseStatusCodeSame(404);
        }
    }

    private function owner(string $email): User
    {
        $owner = new User($email, 'Alice');
        $owner->verifyEmail(new \DateTimeImmutable('2026-09-01'));
        $this->em()->persist($owner);
        $this->em()->flush();

        return $owner;
    }

    private function listing(User $owner, string $slug, ?string $checked, AccommodationStatus $status = AccommodationStatus::Published, bool $priced = true, string $created = '2026-10-01'): Accommodation
    {
        $home = AccommodationFactory::createOne(['owner' => $owner, 'slug' => $slug, 'status' => $status]);

        if (null !== $checked) {
            $home->markCalendarChecked(new \DateTimeImmutable($checked));
        }
        // The factory creates it "today": before the frozen date, like a real listing.
        $this->em()->getConnection()->executeStatement('UPDATE accommodation SET created_at = ? WHERE slug = ?', [$created, $slug]);
        $this->em()->flush();

        if ($priced) {
            PricePeriodFactory::createOne([
                'accommodation' => $home,
                'startDate' => new \DateTimeImmutable('2027-04-01'),
                'endDate' => new \DateTimeImmutable('2027-10-01'),
            ]);
        }

        return $home;
    }

    private function isUpToDate(Accommodation $home): bool
    {
        $this->em()->clear();
        $fresh = $this->em()->find(Accommodation::class, $home->getId());
        self::assertNotNull($fresh);

        return $fresh->isCalendarUpToDate(self::getContainer()->get(\Psr\Clock\ClockInterface::class)->now());
    }

    /**
     * Runs the hourly command.
     *
     * @return list<Email> the emails it sent
     */
    private function remind(): array
    {
        $before = \count(self::getMailerMessages());
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find('app:calendars:remind'));
        self::assertSame(0, $tester->execute([]));

        return array_values(array_filter(
            \array_slice(self::getMailerMessages(), $before),
            static fn (object $message): bool => $message instanceof Email,
        ));
    }

    /** @param list<Email> $mails */
    private function onlyMail(array $mails): Email
    {
        self::assertCount(1, $mails);

        return $mails[0];
    }

    private static function keyIn(Email $mail): string
    {
        if (1 !== preg_match('#/calendrier-a-jour/([^/\s]+)$#m', (string) $mail->getTextBody(), $matches)) {
            self::fail('No confirmation link in the email.');
        }

        return $matches[1];
    }

    private function post(string $key, string $action): void
    {
        $this->client->request('POST', '/api/calendar-reminders/'.$key.'/'.$action, server: ['CONTENT_TYPE' => 'application/json']);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}

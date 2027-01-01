<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Accommodation;
use App\Entity\Photo;
use App\Entity\User;
use App\Enum\AccommodationStatus;
use App\Enum\HeardFrom;
use App\Factory\AccommodationFactory;
use App\Factory\DistrictFactory;
use App\Factory\PricePeriodFactory;
use App\Reference\TermsOfUse;
use App\Tests\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;

/** An owner invites another; both listings are put forward once the newcomer's is online. */
final class ReferralApiTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime('2027-03-01 11:00:00');
    }

    public function testBothOwnersArePutForwardWhenTheInvitedOneGoesOnline(): void
    {
        $alice = $this->owner('alice@example.com');
        $this->listing($alice, 'chez-alice');
        $code = $this->codeOf($alice);
        self::assertMatchesRegularExpression('/^[a-z2-9]{8}$/', $code);
        self::assertSame($code, $this->codeOf($alice), 'the code never changes');

        // Bob signs up with her link, confirms his address: nothing is given yet.
        $this->register('bob@example.com', strtoupper($code));
        self::assertResponseStatusCodeSame(202);
        $bob = $this->find('bob@example.com');
        self::assertSame(HeardFrom::OtherOwner, $bob->getHeardFrom());
        $bob->verifyEmail(new \DateTimeImmutable());
        $this->em()->flush();
        self::assertSame([], $this->featured());

        $this->listing($bob, 'chez-bob', AccommodationStatus::Draft);
        $this->publish($bob, 'chez-bob');

        $to = [];
        foreach (self::getMailerMessages() as $mail) {
            if ($mail instanceof Email && str_contains((string) $mail->getSubject(), 'mise en avant')) {
                $to[] = $mail->getTo()[0]->getAddress();
                self::assertStringContainsString('mercredi 31 mars 2027', (string) $mail->getTextBody());
                // Neither learns who the other is from the site.
                self::assertDoesNotMatchRegularExpression('/alice|bob/i', str_replace(['Bonjour Alice', 'Bonjour Bob'], '', (string) $mail->getTextBody()));
            }
        }
        sort($to);
        self::assertSame(['alice@example.com', 'bob@example.com'], $to);
        self::assertSame(['chez-alice', 'chez-bob'], $this->featured());

        $this->client->loginUser($this->find('alice@example.com'), 'main');
        $this->client->request('GET', '/api/owner/me/referral');
        self::assertSame(['code' => $code, 'published' => 1, 'featuredUntil' => '2027-03-31'], $this->json());

        // It ends by itself.
        static::mockTime('2027-04-01 11:00:00');
        self::assertSame([], $this->featured());
    }

    public function testTheInvitationCountsOnceAndNobodyKeepsTheHomePage(): void
    {
        $alice = $this->owner('alice@example.com');
        $this->listing($alice, 'chez-alice');

        foreach (range(1, 5) as $i) {
            $guest = $this->owner("invite$i@example.com");
            $guest->setReferredBy($this->find('alice@example.com'));
            $this->listing($guest, "logement-$i", AccommodationStatus::Draft);
            $this->publish($guest, "logement-$i");
        }
        // Five invitations: 90 days ahead at most.
        self::assertSame('2027-05-30', $this->find('alice@example.com')->getFeaturedUntil()?->format('Y-m-d'));

        // Taking a listing off and back on earns nothing more.
        $guest = $this->find('invite1@example.com');
        $before = $guest->getFeaturedUntil();
        $this->client->loginUser($guest, 'main');
        $this->client->request('POST', '/api/owner/accommodations/logement-1/archive', server: ['CONTENT_TYPE' => 'application/json']);
        $this->publish($guest, 'logement-1');
        self::assertEquals($before, $this->find('invite1@example.com')->getFeaturedUntil());

        // More owners than places: three at a time, not the same ones the next day.
        $today = $this->featured();
        self::assertCount(3, $today);
        static::mockTime('2027-03-02 11:00:00');
        self::assertNotSame($today, $this->featured());
    }

    public function testAnUnknownCodeNeverPreventsASignUp(): void
    {
        $this->register('carol@example.com', 'nimporte');

        self::assertResponseStatusCodeSame(202);
        self::assertNull($this->find('carol@example.com')->getReferredBy());
    }

    public function testTheLinkIsForConnectedOwnersOnly(): void
    {
        $this->client->request('GET', '/api/owner/me/referral');

        self::assertResponseStatusCodeSame(401);
    }

    private function owner(string $email): User
    {
        $owner = new User($email, ucfirst(explode('@', $email)[0]));
        $owner->verifyEmail(new \DateTimeImmutable());
        $owner->acceptTerms(TermsOfUse::VERSION, new \DateTimeImmutable());
        $this->em()->persist($owner);
        $this->em()->flush();

        return $owner;
    }

    private function listing(User $owner, string $slug, AccommodationStatus $status = AccommodationStatus::Published): Accommodation
    {
        $home = AccommodationFactory::createOne([
            'owner' => $owner,
            'slug' => $slug,
            'status' => $status,
            'description' => str_repeat('Un logement sous les pins. ', 4),
            'district' => DistrictFactory::createOne(),
        ]);
        $this->em()->persist(new Photo($home, 1200, 800));
        PricePeriodFactory::createOne(['accommodation' => $home, 'startDate' => new \DateTimeImmutable('2027-04-01'), 'endDate' => new \DateTimeImmutable('2027-10-01')]);
        $this->em()->flush();
        $this->em()->refresh($home);

        return $home;
    }

    private function publish(User $owner, string $slug): void
    {
        $this->client->loginUser($owner, 'main');
        $this->client->request('POST', '/api/owner/accommodations/'.$slug.'/publish', server: ['CONTENT_TYPE' => 'application/json']);
        self::assertResponseIsSuccessful();
    }

    private function register(string $email, string $referrer): void
    {
        $this->client->request('POST', '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode([
            'email' => $email,
            'displayName' => 'Bob',
            'password' => 'chevalpileagrafe',
            'termsAccepted' => true,
            'referrer' => $referrer,
        ]));
    }

    private function codeOf(User $owner): string
    {
        $this->client->loginUser($owner, 'main');
        $this->client->request('GET', '/api/owner/me/referral');
        self::assertResponseIsSuccessful();

        return (string) $this->json()['code'];
    }

    /** @return list<string> */
    private function featured(): array
    {
        $this->client->request('GET', '/api/featured-accommodations', server: ['HTTP_ACCEPT' => 'application/ld+json']);
        self::assertResponseIsSuccessful();
        /** @var list<array{slug: string}> $homes */
        $homes = $this->json()['member'];

        return array_column($homes, 'slug');
    }

    private function find(string $email): User
    {
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertNotNull($user);

        return $user;
    }

    /** @return array<string, mixed> */
    private function json(): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}

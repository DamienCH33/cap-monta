<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Accommodation;
use App\Entity\District;
use App\Entity\Photo;
use App\Entity\PricePeriod;
use App\Entity\User;
use App\Enum\AccommodationType;
use App\Enum\Resort;
use App\Factory\DistrictFactory;
use App\Reference\TermsOfUse;
use App\Tests\Support\AnnouncedPages;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OwnerAccommodationApiTest extends WebTestCase
{
    use AnnouncedPages;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        // Every test starts from an empty database: no leftover owner or slug.
        (new ORMPurger($this->em))->purge();
    }

    public function testAnAnonymousVisitorIsRejected(): void
    {
        $this->client->request('GET', '/api/owner/accommodations');

        self::assertResponseStatusCodeSame(401);
    }

    public function testTheOwnerSeesAllHisAccommodationsDraftsIncluded(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $bob = $this->createOwner('bob@example.com');
        $this->createAccommodation('alice-published', $alice, published: true);
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->createAccommodation('bob-published', $bob, published: true);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->client->request('GET', '/api/owner/accommodations');

        self::assertResponseIsSuccessful();
        $data = $this->json();
        self::assertSame(
            [['alice-draft', 'draft'], ['alice-published', 'published']],
            array_map(static fn (array $item): array => [$item['slug'], $item['status']], $data['member']),
        );
    }

    public function testTheOwnerCanReadHisDraft(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->client->request('GET', '/api/owner/accommodations/alice-draft');

        self::assertResponseIsSuccessful();
        self::assertSame('draft', $this->json()['status']);
    }

    public function testSomeoneElsesAccommodationIsNotFound(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $bob = $this->createOwner('bob@example.com');
        $this->createAccommodation('bob-draft', $bob, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->client->request('GET', '/api/owner/accommodations/bob-draft');

        // 404 and not 403: a 403 would confirm that the slug exists.
        self::assertResponseStatusCodeSame(404);
    }

    private const VALID_PAYLOAD = ['resort' => 'euronat', 'type' => 'mobile_home', 'capacity' => 6, 'bedrooms' => 2];

    public function testAnAnonymousVisitorCannotCreate(): void
    {
        $this->post(self::VALID_PAYLOAD);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnEmptyPayloadNamesEveryMissingField(): void
    {
        $this->client->loginUser($this->createOwnerAndFlush(), 'main');
        $this->post([]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            ['resort', 'type', 'capacity', 'bedrooms'],
            array_column($this->json()['violations'], 'propertyPath'),
        );
    }

    public function testANewAccommodationIsADraftOwnedByTheCaller(): void
    {
        $this->client->loginUser($this->createOwnerAndFlush(), 'main');
        $this->post(self::VALID_PAYLOAD);

        self::assertResponseStatusCodeSame(201);
        $created = $this->json();
        self::assertSame('mobil-home-euronat-6-personnes', $created['slug']);
        self::assertSame('draft', $created['status']);

        // It shows up in the caller's own list: he is the owner.
        $this->client->request('GET', '/api/owner/accommodations');
        self::assertSame(['mobil-home-euronat-6-personnes'], array_column($this->json()['member'], 'slug'));
    }

    public function testATakenSlugGetsASuffix(): void
    {
        $this->client->loginUser($this->createOwnerAndFlush(), 'main');
        $this->post(self::VALID_PAYLOAD);
        $this->post(self::VALID_PAYLOAD);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('mobil-home-euronat-6-personnes-2', $this->json()['slug']);
    }

    public function testAnUnknownDistrictIsRejected(): void
    {
        $this->client->loginUser($this->createOwnerAndFlush(), 'main');
        $this->post(['resort' => 'chm', 'type' => 'bungalow', 'capacity' => 8, 'bedrooms' => 3, 'district' => 'atlantide']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAnEuronatListingTakesAnEuronatSectorButNotACHMDistrict(): void
    {
        DistrictFactory::createOne(['name' => 'Europe', 'slug' => 'euronat-europe', 'resort' => Resort::Euronat, 'area' => null]);
        DistrictFactory::createOne(['name' => 'Sables', 'resort' => Resort::Chm]);
        $this->client->loginUser($this->createOwnerAndFlush(), 'main');

        $this->post([...self::VALID_PAYLOAD, 'district' => 'euronat-europe']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('Europe', $this->json()['district']);

        $this->post([...self::VALID_PAYLOAD, 'district' => 'sables']);
        self::assertResponseStatusCodeSame(422, 'a CHM district cannot hold an Euronat listing');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(array $payload): void
    {
        $this->client->request(
            'POST',
            '/api/owner/accommodations',
            server: ['CONTENT_TYPE' => 'application/ld+json'],
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    private function createOwnerAndFlush(): User
    {
        $owner = $this->createOwner('alice@example.com');
        $this->em->flush();

        return $owner;
    }

    public function testAnAnonymousVisitorCannotEdit(): void
    {
        $this->patch('anything', ['capacity' => 2]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testOnlyTheFieldsSentAreChanged(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('alice-draft', ['capacity' => 6, 'description' => 'Nouvelle description']);

        self::assertResponseIsSuccessful();
        $edited = $this->json();
        self::assertSame(6, $edited['capacity']);
        self::assertSame('Nouvelle description', $edited['description']);
        self::assertSame(2, $edited['bedrooms'], 'A field that was not sent keeps its value.');
        self::assertSame('alice-draft', $edited['slug']);
    }

    public function testAPublishedAccommodationCannotBecomeIncomplete(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $description = str_repeat('Vue sur la pinède. ', 4);
        $accommodation = new Accommodation('alice-euronat', Resort::Euronat, AccommodationType::Bungalow, 6, 3, $description, $alice);
        $accommodation->addPhoto(new Photo($accommodation, 1600, 1066));
        $accommodation->publish(hasUpcomingRate: true);
        $this->em->persist($accommodation);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('alice-euronat', ['description' => '']);

        self::assertResponseStatusCodeSame(422);

        // Nothing was written: the description is still the original one.
        $this->client->request('GET', '/api/owner/accommodations/alice-euronat');
        self::assertSame(trim($description), trim((string) $this->json()['description']));
    }

    public function testSomeoneElsesAccommodationCannotBeEdited(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $bob = $this->createOwner('bob@example.com');
        $this->createAccommodation('bob-draft', $bob, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('bob-draft', ['capacity' => 2]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheSlugCannotBeChanged(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('alice-draft', ['slug' => 'pirate']);

        self::assertResponseStatusCodeSame(400);
    }

    public function testAnOutOfRangeValueIsRejected(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('alice-draft', ['capacity' => 40]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['capacity'], array_column($this->json()['violations'], 'propertyPath'));
    }

    public function testAPhoneOrAnEmailTypedInTheDescriptionIsRefused(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('alice-draft', ['description' => 'Joli mobil-home. Réservation au 06 12 34 56 78 ou alice.martin@gmail.com, à bientôt !']);

        self::assertResponseStatusCodeSame(422);
        $violations = $this->json()['violations'];
        self::assertSame(['description'], array_column($violations, 'propertyPath'));
        self::assertStringContainsString('« 06 12 34 56 78 », « alice.martin@gmail.com »', $violations[0]['message']);

        // A distance or a surface is not a phone number.
        $this->patch('alice-draft', ['description' => 'Plage à 150 m, 32 m² et terrasse de 12 m², arrivée à 16 h.']);
        self::assertResponseIsSuccessful();
    }

    public function testTheOwnerNamesHisHomeAndVisitorsSeeIt(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-home', $alice, published: true);
        $this->em->flush();
        $this->client->loginUser($alice, 'main');

        // Spaces typed by mistake do not reach the page.
        $this->patch('alice-home', ['name' => "  Le petit nid  d’Évelyne, n° 2 & Cie\n"]);
        self::assertResponseStatusCodeSame(422);
        $this->patch('alice-home', ['name' => "  Le petit nid  d’Évelyne & Cie\n"]);
        self::assertResponseIsSuccessful();
        self::assertSame('Le petit nid d’Évelyne & Cie', $this->json()['name']);

        $this->client->request('GET', '/api/accommodations/alice-home');
        self::assertSame('Le petit nid d’Évelyne & Cie', $this->json()['name']);
        $this->client->request('GET', '/api/accommodations');
        self::assertSame(['Le petit nid d’Évelyne & Cie'], array_column($this->json()['member'], 'name'));

        // Another edit keeps it; null removes it.
        $this->patch('alice-home', ['capacity' => 5]);
        self::assertSame('Le petit nid d’Évelyne & Cie', $this->json()['name']);
        $this->patch('alice-home', ['name' => null]);
        self::assertResponseIsSuccessful();
        self::assertNull($this->json()['name']);
    }

    public function testANameCanBeGivenAtCreationWithoutChangingTheAddress(): void
    {
        $this->client->loginUser($this->createOwnerAndFlush(), 'main');
        $this->post([...self::VALID_PAYLOAD, 'name' => 'La cabane bleue']);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('La cabane bleue', $this->json()['name']);
        self::assertSame('mobil-home-euronat-6-personnes', $this->json()['slug']);
    }

    #[DataProvider('refusedNames')]
    public function testANameHoldsNoContactNorLink(string $name, string $message): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('alice-draft', ['name' => $name]);

        self::assertResponseStatusCodeSame(422);
        $violations = $this->json()['violations'];
        self::assertSame(['name'], array_values(array_unique(array_column($violations, 'propertyPath'))));
        self::assertStringContainsString($message, implode("\n", array_column($violations, 'message')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedNames(): iterable
    {
        yield 'too short' => [' ab ', 'au moins 3 caractères'];
        yield 'too long' => [str_repeat('a', 41), 'dépasser 40 caractères'];
        yield 'phone' => ['Appelez 06 12 34 56 78', '« 06 12 34 56 78 »'];
        yield 'email' => ['alice.martin@gmail.com', '« alice.martin@gmail.com »'];
        yield 'link' => ['www.mon-site.fr', 'accepte seulement les lettres'];
        yield 'markup' => ['<b>Promo</b>', 'accepte seulement les lettres'];
    }

    public function testAnAmenityOutsideTheListIsRejected(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('alice-draft', ['amenities' => ['wifi', 'jacuzzi']]);

        self::assertResponseStatusCodeSame(422);
        $violations = $this->json()['violations'];
        self::assertSame(['amenities[1]'], array_column($violations, 'propertyPath'));
        self::assertSame('Équipement inconnu : "jacuzzi".', $violations[0]['message']);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function patch(string $slug, array $payload): void
    {
        $this->client->request(
            'PATCH',
            '/api/owner/accommodations/'.$slug,
            server: ['CONTENT_TYPE' => 'application/merge-patch+json'],
            content: json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    public function testAnAnonymousVisitorCannotPublish(): void
    {
        $this->transition('anything', 'publish');

        self::assertResponseStatusCodeSame(401);
    }

    public function testACompleteDraftGoesOnline(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->transition('alice-draft', 'publish');

        self::assertResponseIsSuccessful();
        self::assertSame('published', $this->json()['status']);

        $this->client->request('GET', '/api/accommodations/alice-draft');
        self::assertResponseIsSuccessful();
    }

    public function testTheEditorIsAlertedOnceWhenAListingGoesOnline(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->transition('alice-draft', 'publish');

        self::assertEmailCount(1);
        $mail = self::getMailerMessage(0);
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', 'moderation@example.com');
        self::assertEmailHeaderSame($mail, 'Subject', 'Nouvelle annonce en ligne : Mobil-home · '.$this->testDistrict()->getName().' — Cap Monta');
        self::assertEmailTextBodyContains($mail, 'alice@example.com');
        self::assertEmailTextBodyContains($mail, '/logement/alice-draft');

        // A double click publishes nothing new, so no second alert.
        $this->transition('alice-draft', 'publish');
        self::assertEmailCount(0);
    }

    public function testSearchEnginesHearOfAListingOnlyWhenWhatTheySeeChanges(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-home', $alice, published: false);
        $this->em->flush();
        $this->client->loginUser($alice, 'main');
        $pages = ['/logement/alice-home', '/quartier/'.$this->testDistrict()->getSlug()];

        $this->patch('alice-home', ['capacity' => 5]);
        self::assertResponseIsSuccessful();
        self::assertSame([], self::announcedPages(), 'A draft is nobody\'s business.');

        $this->transition('alice-home', 'publish');
        self::assertSame($pages, self::announcedPages());

        $this->transition('alice-home', 'publish');
        self::assertSame([], self::announcedPages(), 'A double click changes nothing.');

        $this->patch('alice-home', ['capacity' => 6]);
        self::assertSame($pages, self::announcedPages());

        $this->transition('alice-home', 'archive');
        self::assertSame($pages, self::announcedPages(), 'They must forget the page too.');
    }

    public function testAnOwnerPublishingInALoopTriggersThreeAlertsADayAtMost(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $alerts = 0;

        for ($round = 0; $round < 5; ++$round) {
            $this->transition('alice-draft', 'publish');
            self::assertResponseIsSuccessful();
            $alerts += \count(self::getMailerMessages());
            $this->transition('alice-draft', 'archive');
        }

        // The listing still goes online every time; only the email to the editor stops.
        self::assertSame(3, $alerts);
    }

    public function testADraftWithoutAnUpcomingRateIsRefusedUntilOneIsAdded(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $home = $this->createAccommodation('alice-draft', $alice, published: false, priced: false);
        $today = new \DateTimeImmutable('today');
        $this->em->persist($this->rate($home, $today->modify('-2 months'), $today));
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->transition('alice-draft', 'publish');

        self::assertResponseStatusCodeSame(422, 'A rate that ends today is over: nobody can book it.');
        self::assertSame('Ajoutez au moins un tarif à venir, sur la page Tarifs du logement.', $this->json()['detail']);
        $this->client->request('GET', '/api/owner/accommodations/alice-draft');
        self::assertFalse($this->json()['hasUpcomingRates']);

        // The client rebooted the kernel: the manager of setUp() no longer knows the listing.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $home = $em->getRepository(Accommodation::class)->findOneBy(['slug' => 'alice-draft']);
        self::assertNotNull($home);
        $em->persist($this->rate($home, $today->modify('+6 months'), $today->modify('+7 months')));
        $em->flush();
        $this->transition('alice-draft', 'publish');

        self::assertResponseIsSuccessful();
        self::assertSame('published', $this->json()['status']);
        self::assertTrue($this->json()['hasUpcomingRates']);
    }

    public function testAListingOnlineWithoutRatesStaysOnlineAndCanBeEdited(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('sans-tarif', $alice, published: true, priced: false);
        $this->createAccommodation('avec-tarif', $alice, published: true);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->patch('sans-tarif', ['bedrooms' => 1]);

        self::assertResponseIsSuccessful();
        self::assertSame('published', $this->json()['status']);

        // « Mon espace » shows the owner which ones to complete.
        $this->client->request('GET', '/api/owner/accommodations');
        $priced = array_column($this->json()['member'], 'hasUpcomingRates', 'slug');
        ksort($priced);
        self::assertSame(['avec-tarif' => true, 'sans-tarif' => false], $priced);
    }

    public function testNoAlertWhenPublicationIsRefused(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->em->persist(new Accommodation('alice-short', Resort::Chm, AccommodationType::MobileHome, 4, 2, 'Trop court', $alice));
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->transition('alice-short', 'publish');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    public function testAnIncompleteDraftIsRefused(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->em->persist(new Accommodation('alice-short', Resort::Chm, AccommodationType::MobileHome, 4, 2, 'Trop court', $alice));
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->transition('alice-short', 'publish');

        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/api/owner/accommodations/alice-short');
        self::assertSame('draft', $this->json()['status']);
    }

    public function testAnUnverifiedOwnerCannotPublish(): void
    {
        $carol = new User('carol@example.com', 'Carol');
        $this->em->persist($carol);
        $this->createAccommodation('carol-draft', $carol, published: false);
        $this->em->flush();

        $this->client->loginUser($carol, 'main');
        $this->transition('carol-draft', 'publish');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('adresse email', (string) $this->json()['detail']);
    }

    public function testGoingOnlineNeedsTheCurrentTermsButAnOnlineListingStays(): void
    {
        $dave = new User('dave@example.com', 'Dave');
        $dave->verifyEmail(new \DateTimeImmutable());
        $dave->acceptTerms('2026-09-17', new \DateTimeImmutable());
        $this->em->persist($dave);
        $this->createAccommodation('dave-draft', $dave, published: false);
        $this->createAccommodation('dave-online', $dave, published: true);
        $this->em->flush();

        $this->client->loginUser($dave, 'main');
        $this->transition('dave-draft', 'publish');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('conditions générales', (string) $this->json()['detail']);

        $this->client->request('GET', '/api/owner/accommodations/dave-online');
        self::assertSame('published', $this->json()['status']);

        $this->client->request('POST', '/api/owner/me/terms', server: ['CONTENT_TYPE' => 'application/json'], content: '{"termsAccepted":true}');
        self::assertResponseIsSuccessful();
        $this->transition('dave-draft', 'publish');
        self::assertResponseIsSuccessful();
    }

    public function testADraftCannotBeArchived(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-draft', $alice, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->transition('alice-draft', 'archive');

        self::assertResponseStatusCodeSame(409);
    }

    public function testAnArchivedAccommodationGoesBackOnlineAtTheSameAddress(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-home', $alice, published: true);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');

        $this->transition('alice-home', 'archive');
        self::assertSame('archived', $this->json()['status']);
        $this->client->request('GET', '/api/accommodations/alice-home');
        self::assertResponseStatusCodeSame(404);

        $this->transition('alice-home', 'publish');
        self::assertSame('published', $this->json()['status']);
        $this->client->request('GET', '/api/accommodations/alice-home');
        self::assertResponseIsSuccessful();
    }

    public function testAListingTakenDownByTheEditorCannotBePutBackByItsOwner(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-home', $alice, published: true)->suspend();
        $this->em->flush();
        $this->client->loginUser($alice, 'main');

        foreach (['publish', 'archive', 'publish'] as $action) {
            $this->transition('alice-home', $action);
        }

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('retirée par Cap Monta', $this->json()['detail']);
        $this->client->request('GET', '/api/owner/accommodations/alice-home');
        self::assertSame('suspended', $this->json()['status']);
        $this->client->request('GET', '/api/accommodations/alice-home');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnOwnerKeepsTenDraftsAtMost(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $this->createAccommodation('alice-online', $alice, published: true);
        for ($i = 1; $i < 10; ++$i) {
            $this->createAccommodation('alice-draft-'.$i, $alice, published: false);
        }
        $this->em->flush();
        $this->client->loginUser($alice, 'main');

        $this->post(self::VALID_PAYLOAD);
        self::assertResponseStatusCodeSame(201);

        $this->post(self::VALID_PAYLOAD);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('10 brouillons', $this->json()['detail']);

        // Finishing one makes room for another.
        $this->transition('alice-draft-1', 'publish');
        self::assertResponseIsSuccessful();
        $this->post(self::VALID_PAYLOAD);
        self::assertResponseStatusCodeSame(201);
    }

    public function testSomeoneElsesAccommodationCannotBePublished(): void
    {
        $alice = $this->createOwner('alice@example.com');
        $bob = $this->createOwner('bob@example.com');
        $this->createAccommodation('bob-draft', $bob, published: false);
        $this->em->flush();

        $this->client->loginUser($alice, 'main');
        $this->transition('bob-draft', 'publish');

        self::assertResponseStatusCodeSame(404);
    }

    private function transition(string $slug, string $action): void
    {
        $this->client->request('POST', '/api/owner/accommodations/'.$slug.'/'.$action);
    }

    public function testACompleteListingIsCreatedAndPublishedInOneGo(): void
    {
        $this->client->loginUser($this->createOwnerAndFlush(), 'main');
        $this->post([
            'resort' => 'euronat',
            'type' => 'bungalow',
            'capacity' => 6,
            'bedrooms' => 3,
            'surface' => 42,
            'amenities' => ['wifi', 'terrasse', 'wifi'],
            'description' => str_repeat('Bungalow lumineux sous les pins. ', 3),
        ]);

        self::assertResponseStatusCodeSame(201);
        $created = $this->json();
        self::assertSame(42, $created['surface']);
        self::assertSame(['wifi', 'terrasse'], $created['amenities'], 'Duplicates are removed.');

        // The photo arrives through its own route (tested in OwnerPhotoApiTest): an entity here.
        $home = $this->em->getRepository(Accommodation::class)->findOneBy(['slug' => $created['slug']]);
        self::assertNotNull($home);
        $home->addPhoto(new Photo($home, 1600, 1066));
        $this->em->persist($this->rate($home, new \DateTimeImmutable('today'), new \DateTimeImmutable('+3 months')));
        $this->em->flush();

        $this->transition((string) $created['slug'], 'publish');

        self::assertResponseIsSuccessful();
        self::assertSame('published', $this->json()['status']);
    }

    private function createOwner(string $email): User
    {
        $owner = new User($email, 'Owner test');
        $owner->verifyEmail(new \DateTimeImmutable());
        $owner->acceptTerms(TermsOfUse::VERSION, new \DateTimeImmutable());
        $this->em->persist($owner);

        return $owner;
    }

    private ?District $sharedDistrict = null;

    private function testDistrict(): District
    {
        // A CHM accommodation needs a district to be published: one shared, found or created.
        // Kept in a property: several accommodations may be persisted before a single flush,
        // and findOneBy() only sees what is already in the database.
        if (null !== $this->sharedDistrict) {
            return $this->sharedDistrict;
        }

        $district = $this->em->getRepository(District::class)->findOneBy(['slug' => 'test-district']);

        if (null === $district) {
            $district = new District('test-district', 'Test district', Resort::Chm);
            $this->em->persist($district);
        }

        return $this->sharedDistrict = $district;
    }

    private function rate(Accommodation $home, \DateTimeImmutable $start, \DateTimeImmutable $end): PricePeriod
    {
        $rate = new PricePeriod($home, $start, $end);

        return $rate->setWeeklyPrice(50000);
    }

    private function createAccommodation(string $slug, User $owner, bool $published, bool $priced = true): Accommodation
    {
        $accommodation = new Accommodation($slug, Resort::Chm, AccommodationType::MobileHome, 4, 2, 'Test accommodation with a description long enough to be published.', $owner);
        $accommodation->setDistrict($this->testDistrict());
        // A published listing needs a photo: an entity is enough, no file is read here.
        $accommodation->addPhoto(new Photo($accommodation, 1600, 1066));

        if ($published) {
            $accommodation->publish(hasUpcomingRate: true);
        }

        $this->em->persist($accommodation);

        if ($priced) {
            $this->em->persist($this->rate($accommodation, new \DateTimeImmutable('today'), new \DateTimeImmutable('+3 months')));
        }

        return $accommodation;
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}

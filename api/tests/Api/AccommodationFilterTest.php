<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Accommodation;
use App\Entity\PricePeriod;
use App\Enum\AccommodationType;
use App\Factory\AccommodationFactory;
use App\Factory\DistrictFactory;
use App\Tests\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class AccommodationFilterTest extends ApiTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    public function testFiltersOnSeveralTypes(): void
    {
        AccommodationFactory::createOne(['slug' => 'a-caravane', 'type' => AccommodationType::Caravan]);
        AccommodationFactory::createOne(['slug' => 'b-bungalow', 'type' => AccommodationType::Bungalow]);
        AccommodationFactory::createOne(['slug' => 'c-mobil-home', 'type' => AccommodationType::MobileHome]);

        self::assertSame(['a-caravane', 'b-bungalow'], $this->slugs('type[]=caravan&type[]=bungalow'));
    }

    public function testFiltersOnSeveralDistricts(): void
    {
        AccommodationFactory::createOne(['slug' => 'a-europa', 'district' => DistrictFactory::named('Europa')]);
        AccommodationFactory::createOne(['slug' => 'b-lalande', 'district' => DistrictFactory::named('Lalande')]);
        AccommodationFactory::createOne(['slug' => 'c-medoc', 'district' => DistrictFactory::named('Médoc')]);

        self::assertSame(['a-europa', 'b-lalande'], $this->slugs('district[]=Europa&district[]=Lalande'));
    }

    public function testStillAcceptsASingleDistrict(): void
    {
        AccommodationFactory::createOne(['slug' => 'a-europa', 'district' => DistrictFactory::named('Europa')]);
        AccommodationFactory::createOne(['slug' => 'b-lalande', 'district' => DistrictFactory::named('Lalande')]);

        self::assertSame(['a-europa'], $this->slugs('district=Europa'));
    }

    public function testRequiresAMinimumOfBedrooms(): void
    {
        AccommodationFactory::createOne(['slug' => 'a-une-chambre', 'bedrooms' => 1]);
        AccommodationFactory::createOne(['slug' => 'b-deux-chambres', 'bedrooms' => 2]);
        AccommodationFactory::createOne(['slug' => 'c-trois-chambres', 'bedrooms' => 3]);

        self::assertSame(['b-deux-chambres', 'c-trois-chambres'], $this->slugs('bedrooms=2'));
    }

    public function testRequiresEveryAmenity(): void
    {
        AccommodationFactory::createOne(['slug' => 'a-complet', 'amenities' => ['wifi', 'terrasse', 'plancha']]);
        AccommodationFactory::createOne(['slug' => 'b-wifi-seul', 'amenities' => ['wifi']]);
        AccommodationFactory::createOne(['slug' => 'c-rien', 'amenities' => []]);

        self::assertSame(['a-complet', 'b-wifi-seul'], $this->slugs('amenities[]=wifi'));
        self::assertSame(['a-complet'], $this->slugs('amenities[]=wifi&amenities[]=terrasse'));
        self::assertSame([], $this->slugs('amenities[]=piscine'));
    }

    public function testSortsByWeeklyPriceWithUnpricedLast(): void
    {
        $cheap = AccommodationFactory::createOne(['slug' => 'a-pas-cher']);
        $expensive = AccommodationFactory::createOne(['slug' => 'b-cher']);
        AccommodationFactory::createOne(['slug' => 'c-sans-tarif']);

        $this->weeklyRate($cheap, 40000);
        $this->weeklyRate($expensive, 70000);

        self::assertSame(['a-pas-cher', 'b-cher', 'c-sans-tarif'], $this->slugs('order=price_asc'));
        self::assertSame(['b-cher', 'a-pas-cher', 'c-sans-tarif'], $this->slugs('order=price_desc'));
    }

    public function testShowsThePriceOfTheSearchedWeekAndNotTheLowestOfTheYear(): void
    {
        $home = AccommodationFactory::createOne(['slug' => 'a-mobil-home']);
        AccommodationFactory::createOne(['slug' => 'b-sans-tarif']);
        $this->weeklyRate($home, 40000, '2027-04-03', '2027-07-31');
        $this->weeklyRate($home, 80000, '2027-07-31', '2027-08-28', 7);

        [$priced, $unpriced] = $this->search('arrival=2027-08-07&departure=2027-08-14');
        self::assertSame(['nights' => 7, 'price' => 80000, 'minimumNights' => 7], $priced['stay'] ?? null);
        self::assertSame(40000, $priced['priceFrom'] ?? null);
        self::assertSame(['nights' => 7, 'price' => null, 'minimumNights' => 1], $unpriced['stay'] ?? null);

        // Dates only partly covered by a rate: no price rather than a wrong one.
        self::assertNull($this->search('arrival=2027-08-21&departure=2027-09-04')[0]['stay']['price'] ?? null);
        // No dates: no stay, the card falls back on the lowest price.
        self::assertNull($this->search('')[0]['stay'] ?? null);
    }

    public function testSortsByThePriceOfTheSearchedStay(): void
    {
        $cheapInWinter = AccommodationFactory::createOne(['slug' => 'a-pas-cher-hors-saison']);
        $steady = AccommodationFactory::createOne(['slug' => 'b-stable']);
        $this->weeklyRate($cheapInWinter, 20000, '2027-02-06', '2027-07-03');
        $this->weeklyRate($cheapInWinter, 90000, '2027-07-03', '2027-08-28');
        $this->weeklyRate($steady, 60000, '2027-02-06', '2027-08-28');

        self::assertSame(['a-pas-cher-hors-saison', 'b-stable'], $this->slugs('order=price_asc'));
        self::assertSame(['b-stable', 'a-pas-cher-hors-saison'], $this->slugs('order=price_asc&arrival=2027-08-07&departure=2027-08-14'));
    }

    public function testRejectsAnUnknownType(): void
    {
        $this->client->request('GET', '/api/accommodations?type[]=yacht', server: ['HTTP_ACCEPT' => 'application/ld+json']);

        // 422 si API Platform refuse la valeur, 400 si c'est StayQuery : les deux sont une erreur du client.
        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 422]);
    }

    /**
     * @return list<string>
     */
    private function slugs(string $query): array
    {
        return array_column($this->search($query), 'slug');
    }

    /**
     * @return list<array{slug: string, priceFrom?: int|null, stay?: array{nights: int, price: int|null, minimumNights: int}|null}>
     */
    private function search(string $query): array
    {
        $this->client->request('GET', '/api/accommodations?'.$query, server: ['HTTP_ACCEPT' => 'application/ld+json']);

        self::assertResponseIsSuccessful();

        /** @var array{member: list<array{slug: string, priceFrom?: int|null, stay?: array{nights: int, price: int|null, minimumNights: int}|null}>} $body */
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return $body['member'];
    }

    private function weeklyRate(Accommodation $accommodation, int $weeklyPrice, string $start = '2027-06-01', string $end = '2027-09-01', int $minimumNights = 1): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $period = new PricePeriod($accommodation, new \DateTimeImmutable($start), new \DateTimeImmutable($end));
        $period->setWeeklyPrice($weeklyPrice);
        $period->setMinimumNights($minimumNights);

        $em->persist($period);
        $em->flush();
    }
}

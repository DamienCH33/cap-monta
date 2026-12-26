<?php

declare(strict_types=1);

namespace App\State;

use App\ApiResource\AccommodationResource;
use App\ApiResource\PhotoResource;
use App\Entity\Accommodation;
use App\Repository\AccommodationRepository;
use App\Repository\PhotoRepository;
use App\Repository\UnavailabilityRepository;
use App\Service\Calendar\AvailabilityStripBuilder;
use App\Service\Photo\PhotoStorage;

/** What a card shows of each home (price, weeks, cover), in one query each and not one per card. */
final readonly class AccommodationCards
{
    public function __construct(
        private AccommodationRepository $accommodations,
        private UnavailabilityRepository $unavailabilities,
        private AvailabilityStripBuilder $stripBuilder,
        private PhotoRepository $photos,
        private PhotoStorage $storage,
    ) {
    }

    /**
     * @param list<Accommodation>          $homes
     * @param array<string, int|null>|null $prices already read by the caller, to sort by price
     *
     * @return list<AccommodationResource>
     */
    public function of(array $homes, ?\DateTimeImmutable $from = null, ?array $prices = null): array
    {
        $slugs = array_map(static fn (Accommodation $home): string => $home->getSlug(), $homes);
        $prices ??= $this->accommodations->findPriceFromBySlugs($slugs);
        $from ??= new \DateTimeImmutable('today');
        $busy = $this->unavailabilities->findForPeriodBySlugs($slugs, $from, $from->modify('+9 weeks'));
        $covers = $this->photos->findCoversBySlugs($slugs);

        return array_map(
            function (Accommodation $home) use ($prices, $busy, $covers, $from): AccommodationResource {
                $slug = $home->getSlug();
                $resource = AccommodationResource::fromEntity(
                    $home,
                    $prices[$slug] ?? null,
                    $this->stripBuilder->build($busy[$slug] ?? [], $from),
                );

                if (isset($covers[$slug])) {
                    $resource->cover = PhotoResource::fromEntity($covers[$slug], $this->storage);
                }

                return $resource;
            },
            $homes,
        );
    }
}

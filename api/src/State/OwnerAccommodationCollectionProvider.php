<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\OwnerAccommodationResource;
use App\Entity\Accommodation;
use App\Entity\User;
use App\Repository\AccommodationRepository;
use App\Repository\PricePeriodRepository;
use App\Service\Photo\PhotoStorage;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * GET /api/owner/accommodations: the logged-in owner's accommodations, every status.
 *
 * @implements ProviderInterface<OwnerAccommodationResource>
 */
final readonly class OwnerAccommodationCollectionProvider implements ProviderInterface
{
    public function __construct(
        private AccommodationRepository $accommodations,
        private Security $security,
        private PhotoStorage $photos,
        private PricePeriodRepository $rates,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<OwnerAccommodationResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $owner = $this->security->getUser();

        // access_control already refuses anonymous visitors: this is a safety net.
        if (!$owner instanceof User) {
            return [];
        }

        $accommodations = $this->accommodations->findByOwner($owner);
        $priced = $this->rates->slugsWithUpcoming($accommodations, $this->clock->now()->setTime(0, 0));

        return array_map(
            fn (Accommodation $accommodation): OwnerAccommodationResource => OwnerAccommodationResource::fromEntity(
                $accommodation,
                $this->photos,
                \in_array($accommodation->getSlug(), $priced, true),
            ),
            $accommodations,
        );
    }
}

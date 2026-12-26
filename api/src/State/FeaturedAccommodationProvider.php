<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\AccommodationResource;
use App\Entity\Accommodation;
use App\Repository\AccommodationRepository;
use Psr\Clock\ClockInterface;

/**
 * GET /api/featured-accommodations: the homes put forward on the home page, thanks to a
 * referral. One per owner, and when there are more than the page shows, they take turns: the
 * first one changes every day. The search ignores all this.
 *
 * @implements ProviderInterface<AccommodationResource>
 */
final readonly class FeaturedAccommodationProvider implements ProviderInterface
{
    public const int MAX = 3;

    public function __construct(
        private AccommodationRepository $accommodations,
        private AccommodationCards $cards,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<AccommodationResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $now = $this->clock->now();
        $byOwner = [];

        foreach ($this->accommodations->findFeatured($now) as $home) {
            $byOwner[(string) $home->getOwner()->getId()] ??= $home;
        }

        /** @var list<Accommodation> $homes */
        $homes = array_values($byOwner);

        if (\count($homes) > self::MAX) {
            $first = (int) $now->format('z') % \count($homes);
            $homes = [...\array_slice($homes, $first), ...\array_slice($homes, 0, $first)];
        }

        return $this->cards->of(\array_slice($homes, 0, self::MAX));
    }
}

<?php

declare(strict_types=1);

namespace App\Service\SearchEngine;

use App\Entity\Accommodation;
use App\Message\TellSearchEngines;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * To call once listings went online, went offline, or changed while online. Only queues the
 * news: the owner never waits for a search engine.
 */
final readonly class SearchEngineNotifier
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    public function listingsChanged(Accommodation ...$listings): void
    {
        $paths = [];

        foreach ($listings as $listing) {
            $paths[] = '/logement/'.$listing->getSlug();

            // Its district page lists it, and is only indexed while it has a listing.
            if (null !== $district = $listing->getDistrict()) {
                $paths[] = '/quartier/'.$district->getSlug();
            }
        }

        if ([] !== $paths) {
            $this->bus->dispatch(new TellSearchEngines(array_values(array_unique($paths))));
        }
    }
}

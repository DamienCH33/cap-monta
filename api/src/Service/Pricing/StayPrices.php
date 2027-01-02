<?php

declare(strict_types=1);

namespace App\Service\Pricing;

use App\Repository\PricePeriodRepository;
use App\Service\Booking\QuoteCalculator;
use App\ValueObject\DateRange;

/**
 * What the searched stay costs in each home, by the same rules as the quote: a card never shows
 * a winter rate for a week in August.
 */
final readonly class StayPrices
{
    public function __construct(
        private PricePeriodRepository $pricePeriods,
        private PriceCalculator $calculator,
    ) {
    }

    /**
     * @param list<string> $slugs
     *
     * @return array<string, array{nights: int, price: int|null, minimumNights: int}> price in cents, null when a night has no published rate
     */
    public function of(array $slugs, \DateTimeImmutable $arrival, \DateTimeImmutable $departure): array
    {
        $nights = (new DateRange($arrival, $departure))->nights();
        $periods = $this->pricePeriods->findCoveringStayBySlugs($slugs, $arrival, $departure);
        $stays = [];

        foreach ($slugs as $slug) {
            $covering = $periods[$slug] ?? [];
            $stays[$slug] = [
                'nights' => $nights,
                'price' => $this->calculator->calculate($covering, $arrival, $departure),
                'minimumNights' => QuoteCalculator::minimumNights($covering),
            ];
        }

        return $stays;
    }
}

<?php

namespace App\Repository;

use App\Entity\Accommodation;
use App\Entity\PricePeriod;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PricePeriod>
 */
class PricePeriodRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PricePeriod::class);
    }

    /**
     * Price periods overlapping the stay, in chronological order.
     *
     * @return list<PricePeriod>
     */
    public function findCoveringStay(
        Accommodation $accommodation,
        \DateTimeImmutable $arrival,
        \DateTimeImmutable $departure,
    ): array {
        $qb = $this->createQueryBuilder('p')
            ->andWhere('p.accommodation = :accommodation')
            ->orderBy('p.startDate', 'ASC')
            ->setParameter('accommodation', $accommodation)
            ->setParameter('arrival', $arrival)
            ->setParameter('departure', $departure);

        StayOverlap::apply($qb, 'p');

        /** @var list<PricePeriod> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    /**
     * The same for several accommodations at once, to avoid one query per card.
     *
     * @param list<string> $slugs
     *
     * @return array<string, list<PricePeriod>> indexed by accommodation slug
     */
    public function findCoveringStayBySlugs(array $slugs, \DateTimeImmutable $arrival, \DateTimeImmutable $departure): array
    {
        if ([] === $slugs) {
            return [];
        }

        $qb = $this->createQueryBuilder('p')
            ->join('p.accommodation', 'a')
            ->andWhere('a.slug IN (:slugs)')
            ->orderBy('p.startDate', 'ASC')
            ->setParameter('slugs', $slugs)
            ->setParameter('arrival', $arrival)
            ->setParameter('departure', $departure);

        StayOverlap::apply($qb, 'p');

        /** @var list<PricePeriod> $rows */
        $rows = $qb->getQuery()->getResult();
        $bySlug = [];

        foreach ($rows as $period) {
            $bySlug[$period->getAccommodation()->getSlug()][] = $period;
        }

        return $bySlug;
    }

    /**
     * Another period of the accommodation overlapping these dates, the edited one excepted.
     */
    public function hasOverlap(Accommodation $accommodation, \DateTimeImmutable $start, \DateTimeImmutable $end, ?PricePeriod $except = null): bool
    {
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->andWhere('p.accommodation = :accommodation')
            ->setParameter('accommodation', $accommodation)
            ->setParameter('arrival', $start)
            ->setParameter('departure', $end);

        StayOverlap::apply($qb, 'p');

        if (null !== $except) {
            $qb->andWhere('p.id != :except')->setParameter('except', $except->getId(), 'uuid');
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * A rate still to come, or running. $except: the period about to be deleted.
     */
    public function hasUpcoming(Accommodation $accommodation, \DateTimeImmutable $from, ?PricePeriod $except = null): bool
    {
        return [] !== array_filter(
            $this->findUpcoming($accommodation, $from),
            static fn (PricePeriod $period): bool => $period !== $except,
        );
    }

    /**
     * Among these accommodations, those with a rate still to come: one query for a whole list.
     *
     * @param list<Accommodation> $accommodations
     *
     * @return list<string> their slugs
     */
    public function slugsWithUpcoming(array $accommodations, \DateTimeImmutable $from): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->createQueryBuilder('p')
            ->select('DISTINCT a.slug')
            ->join('p.accommodation', 'a')
            ->andWhere('a IN (:accommodations)')
            ->andWhere('p.endDate > :from')
            ->setParameter('accommodations', $accommodations)
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getSingleColumnResult();

        return $slugs;
    }

    /**
     * Every period of the accommodation, oldest first.
     *
     * @return list<PricePeriod>
     */
    public function findAllFor(Accommodation $accommodation): array
    {
        /** @var list<PricePeriod> $result */
        $result = $this->findBy(['accommodation' => $accommodation], ['startDate' => 'ASC']);

        return $result;
    }

    /**
     * Les périodes tarifaires encore d'actualité, de la plus proche à la plus lointaine.
     *
     * @return list<PricePeriod>
     */
    public function findUpcoming(Accommodation $accommodation, \DateTimeImmutable $from): array
    {
        $qb = $this->createQueryBuilder('p')
            ->andWhere('p.accommodation = :accommodation')
            ->andWhere('p.endDate > :from')
            ->orderBy('p.startDate', 'ASC')
            ->setParameter('accommodation', $accommodation)
            ->setParameter('from', $from, Types::DATE_IMMUTABLE);

        /** @var list<PricePeriod> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }
}

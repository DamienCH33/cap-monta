<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Accommodation;
use App\Entity\BookingRequest;
use App\Entity\BookingTrackingLink;
use App\Entity\Unavailability;
use App\Entity\User;
use App\Enum\BookingRequestStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<BookingRequest>
 */
class BookingRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BookingRequest::class);
    }

    /**
     * Every request on the owner's accommodations, the most recent first.
     *
     * @return list<BookingRequest>
     */
    public function findForOwner(User $owner): array
    {
        /** @var list<BookingRequest> $result */
        $result = $this->createQueryBuilder('b')
            ->addSelect('a', 'd')
            ->join('b.accommodation', 'a')
            ->leftJoin('a.district', 'd')
            ->andWhere('a.owner = :owner')
            ->orderBy('b.createdAt', 'DESC')
            ->setParameter('owner', $owner->getId(), UuidType::NAME)
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Among these requests, the pending ones whose dates were taken since they arrived (another
     * request accepted, dates blocked). One query for the whole inbox, not one per request.
     *
     * @param list<BookingRequest> $requests
     *
     * @return array<string, true> request ids (RFC 4122) as keys
     */
    public function pendingWithTakenDates(array $requests): array
    {
        $pending = array_values(array_filter($requests, static fn (BookingRequest $request): bool => $request->isPending()));

        if ([] === $pending) {
            return [];
        }

        // The overlap rule of StayOverlap, written against the request's own dates.
        /** @var list<array{id: Uuid|string}> $rows */
        $rows = $this->createQueryBuilder('b')
            ->select('b.id')
            ->andWhere('b.id IN (:ids)')
            ->andWhere(sprintf(
                'EXISTS (SELECT 1 FROM %s u WHERE u.accommodation = b.accommodation AND u.startDate < b.endDate AND u.endDate > b.startDate)',
                Unavailability::class,
            ))
            ->setParameter('ids', array_map(static fn (BookingRequest $request): string => $request->getId()->toRfc4122(), $pending), ArrayParameterType::STRING)
            ->getQuery()
            ->getArrayResult();

        $taken = [];

        foreach ($rows as $row) {
            $id = $row['id'];
            $taken[$id instanceof Uuid ? $id->toRfc4122() : (string) $id] = true;
        }

        return $taken;
    }

    /**
     * The other requests still waiting on the same accommodation for dates that overlap.
     *
     * @return list<BookingRequest>
     */
    public function findPendingOverlapping(BookingRequest $request): array
    {
        $qb = $this->createQueryBuilder('b')
            ->andWhere('b.accommodation = :accommodation')
            ->andWhere('b.status = :pending')
            ->andWhere('b.id != :id')
            ->setParameter('accommodation', $request->getAccommodation())
            ->setParameter('pending', BookingRequestStatus::Pending)
            ->setParameter('id', $request->getId(), UuidType::NAME)
            ->setParameter('arrival', $request->getStartDate())
            ->setParameter('departure', $request->getEndDate());

        StayOverlap::apply($qb, 'b');

        /** @var list<BookingRequest> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    /**
     * For the editor's report: the requests received since, and the older ones answered or
     * expired since. Listings and owners come with them; by owner, then by stay.
     *
     * @return list<BookingRequest>
     */
    public function findReceivedOrSettledSince(\DateTimeImmutable $since): array
    {
        /** @var list<BookingRequest> $result */
        $result = $this->createQueryBuilder('b')
            ->innerJoin('b.accommodation', 'a')->addSelect('a')
            ->innerJoin('a.owner', 'o')->addSelect('o')
            ->leftJoin('a.district', 'd')->addSelect('d')
            ->andWhere('b.createdAt >= :since OR b.respondedAt >= :since OR (b.status = :expired AND b.expiresAt >= :since)')
            ->setParameter('since', $since, 'datetimetz_immutable')
            ->setParameter('expired', BookingRequestStatus::Expired)
            ->orderBy('o.displayName')
            ->addOrderBy('o.email')
            ->addOrderBy('b.startDate')
            ->addOrderBy('b.createdAt')
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * Pending requests past their deadline or whose arrival day has come: the command's catch-up
     * when the delayed message was lost (worker stopped, deploy...).
     *
     * @return list<BookingRequest>
     */
    public function findDueForExpiry(\DateTimeImmutable $now): array
    {
        /** @var list<BookingRequest> $result */
        $result = $this->createQueryBuilder('b')
            ->andWhere('b.status = :pending')
            ->andWhere('b.expiresAt <= :now OR b.startDate <= :today')
            ->setParameter('pending', BookingRequestStatus::Pending)
            ->setParameter('now', $now, 'datetimetz_immutable')
            ->setParameter('today', $now->setTime(0, 0), 'date_immutable')
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function hasPendingDuplicate(Accommodation $accommodation, string $email, \DateTimeImmutable $arrival, \DateTimeImmutable $departure): bool
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->andWhere('b.accommodation = :accommodation')
            ->andWhere('b.status = :pending')
            ->andWhere('b.guestEmail = :email')
            ->andWhere('b.startDate = :arrival')
            ->andWhere('b.endDate = :departure')
            ->setParameter('accommodation', $accommodation)
            ->setParameter('pending', BookingRequestStatus::Pending)
            ->setParameter('email', mb_strtolower(trim($email)))
            ->setParameter('arrival', $arrival, 'date_immutable')
            ->setParameter('departure', $departure, 'date_immutable')
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    /**
     * The guest's requests still in play: waiting for an answer, or accepted and not over yet.
     *
     * @return list<BookingRequest>
     */
    public function findOngoingForGuest(string $email, \DateTimeImmutable $today): array
    {
        /** @var list<BookingRequest> $result */
        $result = $this->createQueryBuilder('b')
            ->addSelect('a')
            ->join('b.accommodation', 'a')
            ->andWhere('b.guestEmail = :email')
            ->andWhere('b.status = :pending OR (b.status = :accepted AND b.endDate > :today)')
            ->orderBy('b.startDate', 'ASC')
            ->setParameter('email', mb_strtolower(trim($email)))
            ->setParameter('pending', BookingRequestStatus::Pending)
            ->setParameter('accepted', BookingRequestStatus::Accepted)
            ->setParameter('today', $today, 'date_immutable')
            ->getQuery()
            ->getResult();

        return $result;
    }

    /**
     * The key arrives in clear (the link); only its hash is stored. The lookup goes through a
     * unique index on the hash: nothing to compare in PHP, so no timing to measure.
     */
    public function findOneByTrackingToken(string $token): ?BookingRequest
    {
        $hash = BookingRequest::hashTrackingToken($token);

        $request = $this->findOneBy(['trackingTokenHash' => $hash]);

        if (null !== $request) {
            return $request;
        }

        /** @var BookingRequest|null $linked */
        $linked = $this->getEntityManager()->createQueryBuilder()
            ->select('b')
            ->from(BookingTrackingLink::class, 'l')
            ->join(BookingRequest::class, 'b', 'WITH', 'l.bookingRequest = b')
            ->andWhere('l.tokenHash = :hash')
            ->setParameter('hash', $hash)
            ->getQuery()
            ->getOneOrNullResult();

        return $linked;
    }
}

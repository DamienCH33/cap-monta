<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements UserLoaderInterface
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly PasswordHasherFactoryInterface $hashers,
    ) {
        parent::__construct($registry, User::class);
    }

    /**
     * Used by the login. The address is stored in lower case (Registrar): « Damien@Example.com »
     * must find the same account.
     *
     * An unknown address costs a password hash too. Without it, the login answered in 25 ms for
     * an unknown address and 500 ms for a known one: anyone could list who has an account.
     */
    public function loadUserByIdentifier(string $identifier): ?User
    {
        $user = $this->findOneBy(['email' => mb_strtolower(trim($identifier))]);

        if (null === $user) {
            $this->hashers->getPasswordHasher(User::class)->hash('timing-equaliser');
        }

        return $user;
    }

    /**
     * Confirmed owners who have neither accepted this version of the terms nor been told of it.
     *
     * @return list<User>
     */
    public function findToTellAboutTerms(string $version): array
    {
        /** @var list<User> $owners */
        $owners = $this->createQueryBuilder('u')
            ->where('u.emailVerifiedAt IS NOT NULL')
            ->andWhere('u.termsVersion IS NULL OR u.termsVersion != :version')
            ->andWhere('u.termsNoticeVersion IS NULL OR u.termsNoticeVersion != :version')
            ->setParameter('version', $version)
            ->orderBy('u.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return $owners;
    }

    /** How many owners invited by this one have put a listing online. */
    public function countRewardedReferralsOf(User $owner): int
    {
        return (int) $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->where('u.referredBy = :owner')
            ->andWhere('u.referralRewardedAt IS NOT NULL')
            ->setParameter('owner', $owner)
            ->getQuery()
            ->getSingleScalarResult();
    }
}

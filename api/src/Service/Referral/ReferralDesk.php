<?php

declare(strict_types=1);

namespace App\Service\Referral;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * An owner invites another with his link. The day the newcomer puts a first listing online, both
 * are put forward on the home page for a month. Nothing is given for a mere sign-up: a listing
 * online means a confirmed address, a description and a photo (Accommodation::publish()).
 */
final readonly class ReferralDesk
{
    public const int FEATURED_DAYS = 30;
    /** Several referrals add up, but nobody holds the home page for a whole season. */
    public const int MAX_DAYS_AHEAD = 90;

    /** No 0/o, 1/l/i: the code may be read aloud or copied by hand. */
    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';
    private const int CODE_LENGTH = 8;

    public function __construct(
        private UserRepository $users,
        private ReferralMailer $mailer,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    /** The owner's own code, made the first time he looks at it. */
    public function codeOf(User $owner): string
    {
        $code = $owner->getReferralCode();

        if (null === $code) {
            $code = self::newCode();
            $owner->setReferralCode($code);
            $this->em->flush();
        }

        return $code;
    }

    /** An unknown code is ignored: a badly copied link must never prevent a sign-up. */
    public function referrer(?string $code): ?User
    {
        $code = mb_strtolower(trim((string) $code));

        return '' === $code ? null : $this->users->findOneBy(['referralCode' => $code]);
    }

    /** To call each time a listing goes online: only the first one of an invited owner counts. */
    public function listingPublished(User $owner): void
    {
        $referrer = $owner->getReferredBy();

        if (null === $referrer || $owner->isReferralRewarded()) {
            return;
        }

        $now = $this->clock->now();
        $owner->markReferralRewarded($now);

        foreach ([$owner, $referrer] as $user) {
            $user->featureUntil($this->extend($user, $now));
        }
        $this->em->flush();

        $this->mailer->thankReferrer($referrer);
        $this->mailer->welcomeReferred($owner);
    }

    private function extend(User $user, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $from = max($now, $user->getFeaturedUntil() ?? $now);

        return min($from->modify(sprintf('+%d days', self::FEATURED_DAYS)), $now->modify(sprintf('+%d days', self::MAX_DAYS_AHEAD)));
    }

    private static function newCode(): string
    {
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; ++$i) {
            $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}

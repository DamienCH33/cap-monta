<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Referral\ReferralDesk;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** The connected owner's invitation link, and what it has brought him. */
final readonly class OwnerReferralController
{
    public function __construct(
        private ReferralDesk $desk,
        private UserRepository $users,
        private ClockInterface $clock,
    ) {
    }

    #[Route('/api/owner/me/referral', name: 'api_owner_me_referral', methods: ['GET'])]
    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        $until = $user->getFeaturedUntil();

        return new JsonResponse([
            'code' => $this->desk->codeOf($user),
            // A number only: who signed up stays between him and the site.
            'published' => $this->users->countRewardedReferralsOf($user),
            'featuredUntil' => null !== $until && $until > $this->clock->now() ? $until->format('Y-m-d') : null,
        ]);
    }
}

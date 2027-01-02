<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\OwnerAccommodationResource;
use App\Entity\Accommodation;
use App\Enum\AccommodationStatus;
use App\Exception\InvalidStatusTransitionException;
use App\Exception\PublicationRefusedException;
use App\Reference\TermsOfUse;
use App\Repository\AccommodationRepository;
use App\Repository\PricePeriodRepository;
use App\Security\Voter\AccommodationVoter;
use App\Service\Moderation\ModerationMailer;
use App\Service\Photo\PhotoStorage;
use App\Service\Referral\ReferralDesk;
use App\Service\SearchEngine\SearchEngineNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * POST /api/owner/accommodations/{slug}/publish and /archive.
 *
 * The rules live in the entity (publish(), archive()); this class only loads the
 * accommodation, asks the voter, and turns domain refusals into HTTP answers the
 * owner can act on: 422 with what to fix, 409 for a transition that makes no sense.
 *
 * @implements ProcessorInterface<mixed, OwnerAccommodationResource>
 */
final readonly class ChangeAccommodationStatusProcessor implements ProcessorInterface
{
    public const PUBLISH = 'publish';
    public const ARCHIVE = 'archive';

    public function __construct(
        private AccommodationRepository $accommodations,
        private EntityManagerInterface $em,
        private Security $security,
        private PhotoStorage $photos,
        private PricePeriodRepository $rates,
        private ClockInterface $clock,
        private ModerationMailer $moderation,
        private ReferralDesk $referrals,
        private SearchEngineNotifier $searchEngines,
        #[Target('moderation_alerts')] private RateLimiterFactoryInterface $alerts,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): OwnerAccommodationResource
    {
        $slug = $uriVariables['slug'] ?? null;
        $accommodation = is_string($slug) ? $this->accommodations->findOneBy(['slug' => $slug]) : null;

        // 404 and not 403 for someone else's accommodation: the slug must not leak.
        if (null === $accommodation || !$this->security->isGranted(AccommodationVoter::EDIT, $accommodation)) {
            throw new NotFoundHttpException();
        }

        $transition = $operation->getExtraProperties()['transition'] ?? null;
        $wasOnline = $accommodation->isPublished();
        $hasUpcomingRate = $this->rates->hasUpcoming($accommodation, $this->clock->now()->setTime(0, 0));

        // Listings already online stay there; going online needs the current terms.
        // An unconfirmed address is refused first, by publish().
        $owner = $accommodation->getOwner();
        if (self::PUBLISH === $transition && !$wasOnline && $owner->isVerified() && !$owner->hasAcceptedTerms(TermsOfUse::VERSION)) {
            throw new UnprocessableEntityHttpException('Nos conditions générales ont changé : acceptez-les depuis « Mon espace », puis publiez votre annonce.');
        }

        try {
            if (self::PUBLISH === $transition) {
                $accommodation->publish($hasUpcomingRate);
            } elseif (self::ARCHIVE === $transition) {
                $accommodation->archive();
            } else {
                throw new \LogicException('Unknown status transition.');
            }
        } catch (PublicationRefusedException $e) {
            throw new UnprocessableEntityHttpException($this->explain($e), $e);
        } catch (InvalidStatusTransitionException $e) {
            throw new ConflictHttpException(AccommodationStatus::Suspended === $accommodation->getStatus() ? "Cette annonce a été retirée par Cap Monta : corrigez-la, puis répondez à l'email reçu pour qu'elle soit remise en ligne." : "Un brouillon n'a jamais été en ligne : il n'y a rien à retirer du site.", $e);
        }

        $this->em->flush();

        if ($wasOnline !== $accommodation->isPublished()) {
            $this->searchEngines->listingsChanged($accommodation);
        }

        if (!$wasOnline && $accommodation->isPublished()) {
            $this->referrals->listingPublished($accommodation->getOwner());
        }

        // The editor hears of every listing that goes online, to check it (photos, text).
        // Not on a double click: publishing an online listing changes nothing.
        // And not in a loop: past three a day for one owner, the listing goes online without an email.
        if (!$wasOnline && $accommodation->isPublished()
            && $this->alerts->create('owner-'.$accommodation->getOwner()->getId())->consume()->isAccepted()) {
            $this->moderation->published($accommodation);
        }

        return OwnerAccommodationResource::fromEntity($accommodation, $this->photos, $hasUpcomingRate);
    }

    private function explain(PublicationRefusedException $e): string
    {
        if ($e->ownerUnverified) {
            return "Confirmez d'abord votre adresse email : le lien vous a été envoyé à l'inscription.";
        }

        return implode("\n", array_map(
            static fn (string $field): string => match ($field) {
                'description' => sprintf("Ajoutez une description d'au moins %d caractères.", Accommodation::MIN_DESCRIPTION_LENGTH),
                'district' => 'Choisissez le quartier du logement.',
                'photos' => 'Ajoutez au moins une photo.',
                'rates' => 'Ajoutez au moins un tarif à venir, sur la page Tarifs du logement.',
            },
            $e->missing,
        ));
    }
}

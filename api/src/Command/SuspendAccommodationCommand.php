<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ListingReport;
use App\Enum\AccommodationStatus;
use App\Repository\AccommodationRepository;
use App\Service\Moderation\ModerationMailer;
use App\Service\SearchEngine\SearchEngineNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Takes a reported listing off the site at once, without deleting it, and tells the owner
 * why. The owner can fix it, not publish it again by himself: once the listing is right, --lift
 * gives him the button back. Every open report on it is marked handled.
 */
#[AsCommand(name: 'app:accommodation:suspend', description: 'Retire une annonce signalée et prévient son propriétaire')]
final readonly class SuspendAccommodationCommand
{
    public function __construct(
        private AccommodationRepository $accommodations,
        private EntityManagerInterface $em,
        private ModerationMailer $mailer,
        private ClockInterface $clock,
        private SearchEngineNotifier $searchEngines,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Adresse de l’annonce (slug)')] string $slug,
        #[Option(description: 'Motif envoyé au propriétaire')] string $reason = 'contenu non conforme aux conditions du site',
        #[Option(description: 'Lève la suspension : le propriétaire peut de nouveau publier')] bool $lift = false,
    ): int {
        $accommodation = $this->accommodations->findOneBy(['slug' => $slug]);

        if (null === $accommodation) {
            $io->error(sprintf('Aucune annonce « %s ».', $slug));

            return 1;
        }

        if ($lift) {
            if (AccommodationStatus::Suspended !== $accommodation->getStatus()) {
                $io->warning('Cette annonce n’est pas suspendue : rien à lever.');

                return 0;
            }

            $accommodation->liftSuspension();
            $this->em->flush();
            $io->success(sprintf('Annonce « %s » débloquée : son propriétaire peut la remettre en ligne.', $slug));

            return 0;
        }

        // Withdrawn by its owner meanwhile: suspended all the same, or he could put it straight back.
        if (!\in_array($accommodation->getStatus(), [AccommodationStatus::Published, AccommodationStatus::Archived], true)) {
            $io->warning('Cette annonce n’a jamais été en ligne, ou est déjà suspendue : rien à retirer.');

            return 0;
        }

        $wasOnline = $accommodation->isPublished();
        $accommodation->suspend();

        foreach ($this->em->getRepository(ListingReport::class)->findBy(['accommodation' => $accommodation, 'handledAt' => null]) as $report) {
            $report->markHandled($this->clock->now());
        }

        $this->em->flush();
        $this->mailer->suspended($accommodation, $reason);

        if ($wasOnline) {
            $this->searchEngines->listingsChanged($accommodation);
        }

        $io->success(sprintf('Annonce « %s » retirée, propriétaire prévenu.', $slug));

        return 0;
    }
}

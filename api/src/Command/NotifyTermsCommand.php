<?php

declare(strict_types=1);

namespace App\Command;

use App\Reference\TermsOfUse;
use App\Repository\UserRepository;
use App\Service\Account\AccountMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tells the owners that the terms of use changed (article 11), once per version: those who
 * have not accepted it yet and were not told. Harmless in the hourly cron job.
 */
#[AsCommand(name: 'app:terms:notify', description: 'Prévient par email les propriétaires que les CGU ont changé (une fois par version)')]
final readonly class NotifyTermsCommand
{
    public function __construct(
        private UserRepository $users,
        private AccountMailer $mailer,
        private EntityManagerInterface $em,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $sent = 0;

        foreach ($this->users->findToTellAboutTerms(TermsOfUse::VERSION) as $owner) {
            $this->mailer->sendTermsChanged($owner);
            $owner->markToldAboutTerms(TermsOfUse::VERSION);
            // One by one: if an email fails, those already told are not told again.
            $this->em->flush();
            ++$sent;
        }

        $io->success(sprintf('%d propriétaire(s) prévenu(s) du changement des CGU.', $sent));

        return 0;
    }
}

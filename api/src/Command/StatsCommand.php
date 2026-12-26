<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Stats\WeeklyReport;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The editor's report, printed instead of emailed: the same figures as Monday's email, at
 * any time. Counts and listing slugs only.
 */
#[AsCommand(name: 'app:stats', description: 'Affiche le bilan du site : demandes, propriétaires, logements, alertes')]
final readonly class StatsCommand
{
    public function __construct(
        private WeeklyReport $report,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln($this->report->text($this->clock->now()));

        return 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Stats\WeeklyReport;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Monday's report to the editor. Run by the hourly cron job: it sends only on Monday, during
 * the hour SEND_HOUR (site time), so once a week without a state to keep. --now sends at once.
 */
#[AsCommand(name: 'app:stats:weekly', description: 'Envoie le bilan de la semaine à l’éditeur (le lundi matin)')]
final readonly class WeeklyStatsCommand
{
    public const int SEND_HOUR = 8;

    public function __construct(
        private WeeklyReport $report,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'Envoyer tout de suite, quel que soit le jour')] bool $now = false): int
    {
        $at = $this->clock->now();

        if (!$now && ('1' !== $at->format('N') || self::SEND_HOUR !== (int) $at->format('G'))) {
            $io->writeln(sprintf('Pas de bilan maintenant : il part le lundi entre %dh et %dh.', self::SEND_HOUR, self::SEND_HOUR + 1));

            return 0;
        }

        $this->report->send($at);
        $io->success('Bilan de la semaine envoyé.');

        return 0;
    }
}

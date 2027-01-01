<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\CalendarReminder\CalendarReminderDesk;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The round of the calendar and rates reminders. Meant for the hourly cron job: an owner is written to
 * once a month at most, and in the daytime only.
 */
#[AsCommand(name: 'app:calendars:remind', description: 'Rappelle aux propriétaires de vérifier leur calendrier et d’ajouter leurs tarifs (une fois par mois au plus)')]
final readonly class RemindCalendarsCommand
{
    public const int FROM_HOUR = 10;
    public const int UNTIL_HOUR = 19;

    public function __construct(
        private CalendarReminderDesk $desk,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'Envoyer même en dehors de la journée')] bool $now = false): int
    {
        $hour = (int) $this->clock->now()->format('G');

        if (!$now && ($hour < self::FROM_HOUR || $hour >= self::UNTIL_HOUR)) {
            $io->writeln(sprintf('Pas de rappel maintenant : ils partent entre %dh et %dh.', self::FROM_HOUR, self::UNTIL_HOUR));

            return 0;
        }

        $io->success(sprintf('%d propriétaire(s) relancé(s) pour leur calendrier ou leurs tarifs.', $this->desk->remind()));

        return 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Service\CalendarReminder;

use App\Entity\Accommodation;
use App\Repository\AccommodationRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * « Votre calendrier est-il à jour ? »: one email a month at most to an owner whose online
 * listing has lost its « Calendrier à jour » badge. He confirms in one click, without logging
 * in, or stops the reminders for good.
 */
final readonly class CalendarReminderDesk
{
    /** « Rien n'a changé » answers this email, not one found again months later. */
    public const int CONFIRM_DAYS = 30;

    public function __construct(
        private AccommodationRepository $accommodations,
        private UserRepository $users,
        private CalendarReminderLinks $links,
        private CalendarReminderMailer $mailer,
        private EntityManagerInterface $em,
        private ClockInterface $clock,
    ) {
    }

    /** @return int the number of owners written to */
    public function remind(): int
    {
        $now = $this->clock->now();
        $sent = 0;

        foreach ($this->staleByOwner($now) as $homes) {
            $owner = $homes[0]->getOwner();
            $this->mailer->remind($owner, $homes, $this->links->keyFor($owner, $now));
            $owner->markCalendarReminded($now);
            // One by one: if an email fails, those already written to are not written to again.
            $this->em->flush();
            ++$sent;
        }

        return $sent;
    }

    /**
     * « Rien n'a changé »: every online calendar that had expired is up to date again.
     *
     * @return list<Accommodation>|null the owner's online listings; null when the link is not valid (any more)
     */
    public function confirm(string $key): ?array
    {
        $now = $this->clock->now();
        $link = $this->links->read($key);

        if (null === $link || $link['sentAt'] < $now->modify(sprintf('-%d days', self::CONFIRM_DAYS))) {
            return null;
        }

        $owner = $this->users->find($link['owner']);

        if (null === $owner) {
            return null;
        }

        $online = array_values(array_filter(
            $this->accommodations->findByOwner($owner),
            static fn (Accommodation $home): bool => $home->isPublished(),
        ));

        foreach ($online as $home) {
            if (!$home->isCalendarUpToDate($now)) {
                $home->markCalendarChecked($now);
            }
        }
        $this->em->flush();

        return $online;
    }

    /** No time limit: stopping must work from any reminder, however old. */
    public function stop(string $key): bool
    {
        $link = $this->links->read($key);
        $owner = null === $link ? null : $this->users->find($link['owner']);

        if (null === $owner) {
            return false;
        }

        $owner->stopCalendarReminders($this->clock->now());
        $this->em->flush();

        return true;
    }

    /**
     * @return list<non-empty-list<Accommodation>>
     */
    private function staleByOwner(\DateTimeImmutable $now): array
    {
        $byOwner = [];
        $limit = $now->modify(sprintf('-%d days', Accommodation::CALENDAR_FRESHNESS_DAYS));

        foreach ($this->accommodations->findToRemindAboutCalendar($limit) as $home) {
            $byOwner[(string) $home->getOwner()->getId()][] = $home;
        }

        return array_values($byOwner);
    }
}

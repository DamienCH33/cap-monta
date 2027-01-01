<?php

declare(strict_types=1);

namespace App\Service\CalendarReminder;

use App\Entity\Accommodation;
use App\Entity\User;
use App\Repository\AccommodationRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * « Votre calendrier est-il à jour ? »: one email a month at most to an owner whose online
 * listing has lost its « Calendrier à jour » badge, or has no rate to come. Both needs share
 * the same email. He confirms his calendar in one click, without logging in, or stops the
 * reminders for good.
 */
final readonly class CalendarReminderDesk
{
    /** « Rien n'a changé » answers this email, not one found again months later. */
    public const int CONFIRM_DAYS = 30;

    /** Time left to add the rates before the first reminder about them. */
    public const int RATES_GRACE_DAYS = 3;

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

        foreach ($this->toRemind($now) as ['owner' => $owner, 'stale' => $stale, 'unpriced' => $unpriced]) {
            $this->mailer->remind($owner, $stale, $unpriced, $this->links->keyFor($owner, $now));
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
     * @return array<string, array{owner: User, stale: list<Accommodation>, unpriced: list<Accommodation>}> by owner id
     */
    private function toRemind(\DateTimeImmutable $now): array
    {
        $byOwner = [];
        $limit = $now->modify(sprintf('-%d days', Accommodation::CALENDAR_FRESHNESS_DAYS));
        $grace = $now->modify(sprintf('-%d days', self::RATES_GRACE_DAYS));

        foreach ([
            'stale' => $this->accommodations->findToRemindAboutCalendar($limit),
            'unpriced' => $this->accommodations->findToRemindAboutRates($limit, $grace, $now->setTime(0, 0)),
        ] as $need => $homes) {
            foreach ($homes as $home) {
                $owner = $home->getOwner();
                $byOwner[(string) $owner->getId()] ??= ['owner' => $owner, 'stale' => [], 'unpriced' => []];
                $byOwner[(string) $owner->getId()][$need][] = $home;
            }
        }

        return $byOwner;
    }
}

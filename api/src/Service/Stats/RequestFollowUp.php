<?php

declare(strict_types=1);

namespace App\Service\Stats;

use App\Entity\BookingRequest;
use App\Enum\BookingRequestStatus;
use App\I18n\Locales;
use App\Repository\BookingRequestRepository;
use App\Service\Booking\BookingDesk;
use App\Service\Mail\MailFormat;

/**
 * The part of the editor's report that follows the requests one by one: what became of those of
 * the week, and which owners let the deadline pass. In French, for the editor only.
 *
 * Listing, stay and owner, as in the email sent for each new request (ModerationMailer): never
 * who the guest is.
 */
final readonly class RequestFollowUp
{
    /** An owner who answers again leaves the list after this time. */
    private const int MISSED_DAYS = 90;

    public function __construct(
        private BookingRequestRepository $requests,
        private SiteStats $stats,
    ) {
    }

    /** One line per request received, answered or expired since; empty when there is none. */
    public function week(\DateTimeImmutable $since): string
    {
        $lines = array_map(
            static fn (BookingRequest $request): string => sprintf(
                '- %s, %s, %s : %s',
                $request->getAccommodation()->title(),
                self::stay($request->getStartDate(), $request->getEndDate()),
                self::oneLine($request->getAccommodation()->getOwner()->getDisplayName()),
                self::outcome($request),
            ),
            $this->requests->findReceivedOrSettledSince($since),
        );

        return [] === $lines ? '' : "DEMANDES DE LA SEMAINE\nReçues ou terminées ces 7 derniers jours, par propriétaire.\n".implode("\n", $lines);
    }

    /** The owners who left at least one request without an answer; empty when there is none. */
    public function ownersToChase(\DateTimeImmutable $now): string
    {
        $lines = array_map(
            static fn (array $owner): string => sprintf('- %s (%s) : %d sans réponse sur %d', self::oneLine($owner['name']), $owner['email'], $owner['missed'], $owner['total']),
            $this->stats->ownersWithMissedRequests($now->modify(sprintf('-%d days', self::MISSED_DAYS))),
        );

        return [] === $lines ? '' : "PROPRIÉTAIRES À RELANCER\nOnt laissé passer le délai d'une demande ces 3 derniers mois.\n".implode("\n", $lines);
    }

    private static function outcome(BookingRequest $request): string
    {
        return match ($request->getStatus()) {
            BookingRequestStatus::Pending => 'en attente jusqu’au '.MailFormat::dateTime($request->getExpiresAt(), Locales::SOURCE),
            BookingRequestStatus::Accepted, BookingRequestStatus::Confirmed, BookingRequestStatus::Completed => 'acceptée'.self::delay($request),
            // Refused by the site, not by the owner: he had just accepted another guest.
            BookingRequestStatus::Declined => BookingDesk::DATES_TAKEN_MESSAGE === $request->getOwnerMessage()
                ? 'refusée automatiquement, dates données à un autre voyageur'
                : 'refusée'.self::delay($request),
            BookingRequestStatus::Expired => 'délai dépassé, sans réponse',
            BookingRequestStatus::Cancelled => 'annulée',
        };
    }

    /** " en 5 h": in hours even beyond a day, to compare with the 72 hours they have. */
    private static function delay(BookingRequest $request): string
    {
        $answered = $request->getRespondedAt();

        if (null === $answered) {
            return '';
        }

        $hours = (int) round(($answered->getTimestamp() - $request->getCreatedAt()->getTimestamp()) / 3600);

        return $hours < 1 ? ' en moins d’une heure' : sprintf(' en %d h', $hours);
    }

    /** "1er au 8 mai 2027", "28 avril au 5 mai 2027", "28 décembre 2026 au 4 janvier 2027". */
    private static function stay(\DateTimeImmutable $from, \DateTimeImmutable $to): string
    {
        $start = match (true) {
            $from->format('Y') !== $to->format('Y') => 'd MMMM y',
            $from->format('m') !== $to->format('m') => 'd MMMM',
            default => 'd',
        };

        return self::day($from, $start).' au '.self::day($to, 'd MMMM y');
    }

    private static function day(\DateTimeImmutable $date, string $pattern): string
    {
        $text = (string) (new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, $pattern))->format($date);

        return (string) preg_replace('/^1(?!\d)/', '1er', $text);
    }

    private static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}

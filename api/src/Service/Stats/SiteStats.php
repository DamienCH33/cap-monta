<?php

declare(strict_types=1);

namespace App\Service\Stats;

use App\Entity\Accommodation;
use App\Enum\BookingRequestStatus;
use App\Enum\HeardFrom;
use App\Enum\Resort;
use Doctrine\DBAL\Connection;

/**
 * The site's figures for its editor, read from what the database already holds: every count
 * goes back to the opening, nothing new is recorded for it. Counts and listing slugs only:
 * never a guest's name, address or message.
 */
final readonly class SiteStats
{
    public function __construct(
        private Connection $db,
    ) {
    }

    /**
     * Booking requests by status, all time.
     *
     * @return array<string, int> status value => count, every status present (0 when none)
     */
    public function requestsByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (BookingRequestStatus $status): string => $status->value, BookingRequestStatus::cases()), 0);

        foreach ($this->db->fetchAllKeyValue('SELECT status, count(*) FROM booking_request GROUP BY status') as $status => $count) {
            $counts[(string) $status] = (int) $count;
        }

        return $counts;
    }

    public function requestsSince(\DateTimeImmutable $since): int
    {
        return (int) $this->db->fetchOne('SELECT count(*) FROM booking_request WHERE created_at >= :since', ['since' => self::instant($since)]);
    }

    /** Average time owners took to accept or decline, in hours; null before any answer. */
    public function averageAnswerHours(): ?float
    {
        $hours = $this->db->fetchOne('SELECT avg(extract(epoch FROM responded_at - created_at)) / 3600 FROM booking_request WHERE responded_at IS NOT NULL');

        return null === $hours || false === $hours ? null : round((float) $hours, 1);
    }

    /**
     * Owners who let at least one request expire, among those received since. Out of the requests
     * that were theirs to answer: a guest who withdrew before any answer does not count.
     *
     * @return list<array{name: string, email: string, missed: int, total: int}> most missed first
     */
    public function ownersWithMissedRequests(\DateTimeImmutable $since): array
    {
        /** @var list<array{name: string, email: string, missed: int|string, total: int|string}> $rows */
        $rows = $this->db->fetchAllAssociative(
            <<<'SQL'
                SELECT u.display_name AS name, u.email,
                       count(*) FILTER (WHERE b.status = 'expired') AS missed,
                       count(*) AS total
                FROM booking_request b
                JOIN accommodation a ON a.id = b.accommodation_id
                JOIN "user" u ON u.id = a.owner_id
                WHERE b.created_at >= :since
                  AND (b.status = 'expired' OR b.responded_at IS NOT NULL)
                GROUP BY u.id
                HAVING count(*) FILTER (WHERE b.status = 'expired') > 0
                ORDER BY missed DESC, u.display_name, u.email
                SQL,
            ['since' => self::instant($since)],
        );

        return array_map(static fn (array $row): array => [
            'name' => $row['name'],
            'email' => $row['email'],
            'missed' => (int) $row['missed'],
            'total' => (int) $row['total'],
        ], $rows);
    }

    /**
     * Owners whose address is confirmed, those with a listing online, and the new ones.
     *
     * @return array{confirmed: int, publishing: int, new: int}
     */
    public function owners(\DateTimeImmutable $since): array
    {
        /** @var array{confirmed: int|string, publishing: int|string, new: int|string} $row */
        $row = $this->db->fetchAssociative(
            <<<'SQL'
                SELECT count(*) AS confirmed,
                       count(*) FILTER (WHERE EXISTS (
                           SELECT 1 FROM accommodation a WHERE a.owner_id = u.id AND a.status = 'published'
                       )) AS publishing,
                       count(*) FILTER (WHERE u.created_at >= :since) AS new
                FROM "user" u
                WHERE u.email_verified_at IS NOT NULL
                SQL,
            ['since' => self::instant($since)],
        );

        return ['confirmed' => (int) $row['confirmed'], 'publishing' => (int) $row['publishing'], 'new' => (int) $row['new']];
    }

    /**
     * Confirmed owners by answer to « Comment avez-vous connu Cap Monta ? ».
     *
     * @return array<string, int> label => count, most frequent first, « sans réponse » last
     */
    public function ownersByChannel(): array
    {
        $rows = $this->db->fetchAllKeyValue(
            'SELECT heard_from, count(*) FROM "user" WHERE email_verified_at IS NOT NULL GROUP BY heard_from ORDER BY count(*) DESC, heard_from NULLS LAST',
        );
        $channels = [];

        foreach ($rows as $value => $count) {
            $label = '' === (string) $value ? 'sans réponse' : (HeardFrom::tryFrom((string) $value)?->label() ?? (string) $value);
            $channels[$label] = (int) $count;
        }

        return $channels;
    }

    /**
     * @return array<string, int> status value => count (published, draft, archived, suspended)
     */
    public function listingsByStatus(): array
    {
        $counts = ['published' => 0, 'draft' => 0, 'archived' => 0, 'suspended' => 0];

        foreach ($this->db->fetchAllKeyValue('SELECT status, count(*) FROM accommodation GROUP BY status') as $status => $count) {
            $counts[(string) $status] = (int) $count;
        }

        return $counts;
    }

    /**
     * Listings online whose calendar was not confirmed for a month: the owners to remind,
     * before guests stop trusting the dates. The editor already receives these addresses
     * when a listing goes online.
     *
     * @return list<array{slug: string, owner: string, checked: string|null}> oldest first, never checked first
     */
    public function staleCalendars(\DateTimeImmutable $now): array
    {
        /** @var list<array{slug: string, owner: string, checked: string|null}> $rows */
        $rows = $this->db->fetchAllAssociative(
            <<<'SQL'
                SELECT a.slug, u.email AS owner, to_char(a.calendar_checked_at, 'DD/MM/YYYY') AS checked
                FROM accommodation a
                JOIN "user" u ON u.id = a.owner_id
                WHERE a.status = 'published'
                  AND (a.calendar_checked_at IS NULL OR a.calendar_checked_at < :limit)
                ORDER BY a.calendar_checked_at ASC NULLS FIRST, a.slug
                SQL,
            ['limit' => self::instant($now->modify(sprintf('-%d days', Accommodation::CALENDAR_FRESHNESS_DAYS)))],
        );

        return $rows;
    }

    /**
     * « Prévenez-moi »: guests waiting, by month of arrival, and alerts left but not yet
     * activated.
     *
     * @return array{waiting: list<array{month: string, resort: string, alerts: int}>, unconfirmed: int}
     */
    public function stayAlerts(\DateTimeImmutable $today): array
    {
        /** @var list<array{month: string, resort: string|null, alerts: int|string}> $rows */
        $rows = $this->db->fetchAllAssociative(
            <<<'SQL'
                SELECT to_char(arrival, 'MM/YYYY') AS month, resort, count(*) AS alerts
                FROM stay_alert
                WHERE confirmed_at IS NOT NULL AND arrival > :today
                GROUP BY to_char(arrival, 'YYYY-MM'), to_char(arrival, 'MM/YYYY'), resort
                ORDER BY to_char(arrival, 'YYYY-MM'), resort NULLS FIRST
                SQL,
            ['today' => $today->format('Y-m-d')],
        );
        $unconfirmed = (int) $this->db->fetchOne('SELECT count(*) FROM stay_alert WHERE confirmed_at IS NULL');

        return [
            'waiting' => array_map(static fn (array $row): array => [
                'month' => $row['month'],
                'resort' => null === $row['resort'] ? 'les deux domaines' : (Resort::tryFrom($row['resort'])?->label() ?? $row['resort']),
                'alerts' => (int) $row['alerts'],
            ], $rows),
            'unconfirmed' => $unconfirmed,
        ];
    }

    /**
     * Week by week since the opening (weeks start on Monday, site time): requests received,
     * owners who confirmed their address, listings created.
     *
     * @return list<array{week: string, requests: int, owners: int, listings: int}> oldest first
     */
    public function history(\DateTimeImmutable $now): array
    {
        /** @var list<array{week: string, requests: int|string, owners: int|string, listings: int|string}> $rows */
        $rows = $this->db->fetchAllAssociative(
            <<<'SQL'
                WITH events AS (
                    SELECT date_trunc('week', created_at) AS week, 1 AS requests, 0 AS owners, 0 AS listings FROM booking_request
                    UNION ALL
                    SELECT date_trunc('week', email_verified_at), 0, 1, 0 FROM "user" WHERE email_verified_at IS NOT NULL
                    UNION ALL
                    SELECT date_trunc('week', created_at), 0, 0, 1 FROM accommodation
                ),
                weeks AS (
                    SELECT generate_series(
                        (SELECT min(week) FROM events),
                        date_trunc('week', CAST(:now AS timestamptz)),
                        interval '1 week'
                    ) AS week
                )
                SELECT to_char(w.week, 'DD/MM/YYYY') AS week,
                       coalesce(sum(e.requests), 0) AS requests,
                       coalesce(sum(e.owners), 0) AS owners,
                       coalesce(sum(e.listings), 0) AS listings
                FROM weeks w
                LEFT JOIN events e ON e.week = w.week
                GROUP BY w.week
                ORDER BY w.week
                SQL,
            ['now' => self::instant($now)],
        );

        return array_map(static fn (array $row): array => [
            'week' => $row['week'],
            'requests' => (int) $row['requests'],
            'owners' => (int) $row['owners'],
            'listings' => (int) $row['listings'],
        ], $rows);
    }

    /** With its offset: compared with TIMESTAMP WITH TIME ZONE columns, the instant is exact. */
    private static function instant(\DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d H:i:sP');
    }
}

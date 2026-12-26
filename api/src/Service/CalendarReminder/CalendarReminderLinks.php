<?php

declare(strict_types=1);

namespace App\Service\CalendarReminder;

use App\Entity\User;
use App\Security\SignedKey;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * The key of a reminder's links: the owner's id and the time it was sent, signed (SignedKey).
 * The time limits « Rien n'a changé »: an old email found again must not vouch for a calendar.
 */
final readonly class CalendarReminderLinks
{
    private const string PURPOSE = 'calendar-reminder|';

    public function __construct(
        #[Autowire('%kernel.secret%')] private string $secret,
    ) {
    }

    public function keyFor(User $owner, \DateTimeImmutable $sentAt): string
    {
        return SignedKey::pack(self::PURPOSE, $owner->getId()->toBinary().pack('J', $sentAt->getTimestamp()), $this->secret);
    }

    /**
     * @return array{owner: Uuid, sentAt: \DateTimeImmutable}|null null for a key the site did not sign
     */
    public function read(string $key): ?array
    {
        $bytes = SignedKey::unpack(self::PURPOSE, $key, $this->secret);

        if (null === $bytes || 24 !== \strlen($bytes)) {
            return null;
        }

        /** @var array{1: int} $time */
        $time = unpack('J', substr($bytes, 16));

        return [
            'owner' => Uuid::fromBinary(substr($bytes, 0, 16)),
            'sentAt' => new \DateTimeImmutable('@'.$time[1]),
        ];
    }
}

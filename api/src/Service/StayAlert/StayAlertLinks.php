<?php

declare(strict_types=1);

namespace App\Service\StayAlert;

use App\Entity\StayAlert;
use App\Security\SignedKey;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/** The key of an alert's links: its id, signed (SignedKey). */
final readonly class StayAlertLinks
{
    private const string PURPOSE = 'stay-alert|';

    public function __construct(
        #[Autowire('%kernel.secret%')] private string $secret,
    ) {
    }

    public function keyFor(StayAlert $alert): string
    {
        return SignedKey::pack(self::PURPOSE, $alert->getId()->toBinary(), $this->secret);
    }

    /** The alert's id, or null for a key the site did not sign. */
    public function idFrom(string $key): ?Uuid
    {
        $id = SignedKey::unpack(self::PURPOSE, $key, $this->secret);

        return null === $id || 16 !== \strlen($id) ? null : Uuid::fromBinary($id);
    }
}

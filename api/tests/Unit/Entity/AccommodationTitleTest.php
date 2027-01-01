<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Accommodation;
use App\Entity\User;
use App\Enum\AccommodationType;
use App\Enum\Resort;
use PHPUnit\Framework\TestCase;

/** What the emails, the tracking pages and the weekly report call a home. */
final class AccommodationTitleTest extends TestCase
{
    public function testTheOwnersNameComesFirstAndIsNotTranslated(): void
    {
        $home = new Accommodation('test', Resort::Euronat, AccommodationType::MobileHome, 4, 2, '', new User('owner@example.com', 'Owner'));
        self::assertSame('Mobil-home · Euronat', $home->title());

        $home->setName('Le petit nid');
        self::assertSame('Le petit nid (Mobil-home · Euronat)', $home->title());
        self::assertSame('Le petit nid (Mobilheim · Euronat)', $home->title('de'));

        $home->setName('   ');
        self::assertNull($home->getName());
        self::assertSame('Mobil-home · Euronat', $home->title());
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Mail;

use App\Service\Mail\MailFormat;
use PHPUnit\Framework\TestCase;

final class MailFormatTest extends TestCase
{
    public function testTheFirstOfTheMonthIsWrittenTheWayOfEachLanguage(): void
    {
        $first = new \DateTimeImmutable('2027-02-01 13:30', new \DateTimeZone('UTC'));

        self::assertSame('lundi 1er février 2027', MailFormat::date($first, 'fr'));
        self::assertSame('lundi 1er février à 14h30', MailFormat::dateTime($first, 'fr'));
        self::assertSame('Monday 1 February 2027', MailFormat::date($first, 'en'));
        self::assertSame('maandag 1 februari 2027', MailFormat::date($first, 'nl'));
        self::assertSame('Montag, 1. Februar 2027', MailFormat::date($first, 'de'));
        self::assertSame('samedi 21 août 2027', MailFormat::date(new \DateTimeImmutable('2027-08-21'), 'fr'));
    }
}

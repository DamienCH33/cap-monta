<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ListingImport;

use App\Service\ListingImport\ContactDetector;
use App\Service\ListingImport\ContactRemoval;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactRemovalTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function texts(): iterable
    {
        yield 'a label' => ['Animaux acceptés. Contact : 06 39 98 00 00.', 'Animaux acceptés.'];
        yield 'a name and two contacts' => ["Petit chien possible.\nSylvie 06 39 98 00 00 ou sylvie@example.com", 'Petit chien possible.'];
        yield 'typed on a phone' => ["caution 300e cheque\nmerci de mappeler au 06-39-98-00-00 apres 18h", 'caution 300e cheque'];
        yield 'an abbreviation' => ["Calme.\nTél. 06 39 98 00 00", 'Calme.'];
        yield 'when to call' => ['Me joindre par sms au 06 39 98 00 00, le soir de préférence. Draps fournis.', 'Draps fournis.'];
        yield 'in brackets' => ['Terrasse (calme) et jardin. N\'hésitez pas à me contacter (06 39 98 00 00)', 'Terrasse (calme) et jardin.'];
        yield 'German' => ['Ruhige Lage. Kontakt: +49 170 1234567 oder max@example.com', 'Ruhige Lage.'];
        yield 'a message' => ["Non fumeur.\nMichel, 06.39.98.00.00 (laisser un message)", 'Non fumeur.'];
        yield 'English' => ["Deposit €300.\nText me on +44 7700 900123", 'Deposit €300.'];
        // What describes the home stays, word for word.
        yield 'at the end of a description' => ['Bungalow 4 personnes, 2 chambres, calme, contact 06.39.98.00.00.', 'Bungalow 4 personnes, 2 chambres, calme.'];
        yield 'before something useful' => ['Réservation par téléphone au 06 39 98 00 00, caution 300 €.', 'Réservation, caution 300 €.'];
        yield 'in the middle' => ['Mobil-home 32 m² - 06 39 98 00 00 - proche plage', 'Mobil-home 32 m² - proche plage'];
        yield 'nothing to remove' => ["Appelez-moi !\n\nBungalow  calme", "Appelez-moi !\n\nBungalow  calme"];
    }

    #[DataProvider('texts')]
    public function testTheContactLeavesWithTheWordsThatIntroduceIt(string $text, string $expected): void
    {
        self::assertSame($expected, ContactRemoval::from($text, new ContactDetector()->find($text)));
    }
}

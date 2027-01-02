<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ListingImport;

use App\Enum\Amenity;
use App\Service\ListingImport\LeftOut;
use App\Service\ListingImport\ListingExtraction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Nothing the owner wrote may disappear in silence: what the reading did not take is quoted back.
 */
final class LeftOutTest extends TestCase
{
    /**
     * @param list<array{string, string, int}> $periods start, end, amount
     * @param list<array{string, string}>      $taken
     * @param list<string>                     $quoted
     */
    #[DataProvider('listings')]
    public function testWhatWasNotTakenIsQuoted(string $text, array $periods, array $taken, array $quoted): void
    {
        self::assertSame($quoted, $this->quotes($text, $periods, $taken));
    }

    /**
     * @return iterable<string, array{string, list<array{string, string, int}>, list<array{string, string}>, list<string>}>
     */
    public static function listings(): iterable
    {
        $juillet = ['2027-07-03', '2027-07-31', 900];

        yield 'everything taken' => [
            "Du 3 au 31 juillet : 900 € la semaine.\nDéjà loué du 7 au 21 août.\nCaution 500 €, ménage 80 € en option.\nFrais du CHM : 18 € par personne du 27/6 au 31/08.",
            [$juillet], [['2027-08-07', '2027-08-21']], [],
        ];
        yield 'a forgotten price' => ["Juillet 900 €\nAoût 1 050 €", [['2027-07-01', '2027-08-01', 900]], [], ['Août 1 050 €']];
        yield 'a price without the euro sign' => ['Hors saison 400 / semaine', [], [], ['Hors saison 400 / semaine']];
        yield 'a price with the cleaning inside' => ['Juillet : 900 euros (avec ménage effectué par vos soins)', [], [], ['Juillet : 900 euros (avec ménage effectué par vos soins)']];
        yield 'charges included' => ['490 € charges comprises hors vacances', [], [], ['490 € charges comprises hors vacances']];
        yield 'a spread' => ['De 350 € à 600 € selon la période', [], [], ['De 350 € à 600 € selon la période']];
        yield 'the same price for two seasons' => [
            "Printemps 450 €\nSeptembre 450 €", [['2027-09-01', '2027-10-01', 450]], [], ['Printemps 450 €', 'Septembre 450 €'],
        ];
        yield 'one month of two' => ['350 € en juin et septembre', [['2027-06-01', '2027-07-01', 350]], [], ['350 € en juin et septembre']];
        yield 'a forgotten taken range' => ['Loué du 17 au 24 juillet et du 7 au 14 août', [$juillet], [['2027-07-17', '2027-07-24']], ['Loué du 17 au 24 juillet et du 7 au 14 août']];
        yield 'taken, next to its rate' => ['03/07 au 31/07 900 €/semaine DÉJÀ LOUÉ', [$juillet], [], ['03/07 au 31/07 900 €/semaine DÉJÀ LOUÉ']];
        yield 'a whole month taken' => ['Août complet', [$juillet], [], ['Août complet']];
        yield 'taken, read in the wrong year' => ['Loué du 7 au 21 août', [], [['2026-08-07', '2026-08-21']], ['Loué du 7 au 21 août']];
        yield 'taken, in a past year for real' => ['Loué du 7 au 21 août 2026', [], [['2026-08-07', '2026-08-21']], []];
        yield 'two ranges side by side' => ['Loué du 7 au 14 août et du 14 au 21 août', [], [['2027-08-07', '2027-08-14'], ['2027-08-14', '2027-08-21']], []];
        yield 'free until' => ["Libre jusqu'au 10 juillet", [], [], ["Libre jusqu'au 10 juillet"]];
        yield 'German' => ["Juli 900 €\nvermietet vom 3. bis 17. Juli", [['2027-07-01', '2027-08-01', 900]], [], ['vermietet vom 3. bis 17. Juli']];
        yield 'English' => ['Booked from July 3 to July 17', [], [], ['Booked from July 3 to July 17']];
        yield 'prices without the euro sign, all taken' => [
            'juin 500 juil 850 aout 900 la sem', [['2027-06-01', '2027-07-01', 500], ['2027-07-01', '2027-08-01', 850], ['2027-08-01', '2027-09-01', 900]], [], [],
        ];
        yield 'prices without the euro sign, one forgotten' => [
            'juin 500 juil 850 aout 900 la sem', [['2027-06-01', '2027-07-01', 500], ['2027-08-01', '2027-09-01', 900]], [], ['juin 500 juil 850 aout 900 la sem'],
        ];
        yield 'last year, for information' => ["Tarifs 2027 (en 2026 c'était 950 € en août)", [$juillet], [], []];
        yield 'this year, in brackets' => ['Tarifs (2027 : 950 € en août)', [$juillet], [], ['Tarifs (2027 : 950 € en août)']];
        yield 'taken, days after the month' => ['Août : 950 € la semaine (loué du 7 au 21)', [['2027-08-01', '2027-09-01', 950]], [], ['Août : 950 € la semaine (loué du 7 au 21)']];
        yield 'no date at all' => ['Mobil-home 4/6 personnes, 2 chambres, terrasse de 10.5 m, loué à la semaine du samedi au samedi, libre septembre 26', [], [], []];
    }

    public function testALongLineIsCutAroundWhatIsMissing(): void
    {
        $quote = $this->quotes(str_repeat('un jardin très calme, ', 12).'disponible du 3 au 17 juillet, '.str_repeat('des pins tout autour, ', 12), [], [])[0];

        self::assertStringContainsString('du 3 au 17 juillet', $quote);
        self::assertStringStartsWith('…', $quote);
        self::assertStringEndsWith('…', $quote);
        self::assertLessThanOrEqual(112, mb_strlen($quote));
    }

    public function testEquipmentWrittenButNotTicked(): void
    {
        self::assertSame(
            [Amenity::Wifi, Amenity::Bikes],
            LeftOut::amenities('TV, wifi, 2 vélos, pas de climatisation, lave-linge en option', [Amenity::Television]),
        );
        self::assertTrue(LeftOut::mentionsPets('Supplément pour animaux, nous consulter'));
        self::assertFalse(LeftOut::mentionsPets('Bungalow au calme'));
    }

    /**
     * @param list<array{string, string, int}> $periods
     * @param list<array{string, string}>      $taken
     *
     * @return list<string>
     */
    private function quotes(string $text, array $periods, array $taken): array
    {
        $extraction = ListingExtraction::fromArray([
            'periods' => array_map(static fn (array $p): array => [
                'label' => 'période', 'start' => $p[0], 'end' => $p[1], 'prices' => [['amount' => $p[2], 'unit' => 'week']], 'minimumNights' => null, 'saturdayArrival' => false,
            ], $periods),
            'unavailable' => array_map(static fn (array $r): array => ['start' => $r[0], 'end' => $r[1]], $taken),
        ]);

        return array_map(
            static fn (string $question): string => 1 === preg_match('/^« (.*) » : pas repris en entier/u', $question, $match) ? $match[1] : $question,
            LeftOut::questions($text, $extraction, new \DateTimeImmutable('2027-01-02')),
        );
    }
}

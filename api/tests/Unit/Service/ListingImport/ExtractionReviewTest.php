<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ListingImport;

use App\Enum\Amenity;
use App\Enum\PriceUnit;
use App\Service\ListingImport\AmenityEvidence;
use App\Service\ListingImport\ExtractionReview;
use App\Service\ListingImport\ExtractionRules;
use App\Service\ListingImport\ListingExtraction;
use App\Service\ListingImport\MonthLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the PHP corrects in the model's answer, without the model.
 */
final class ExtractionReviewTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function labels(): iterable
    {
        yield 'one month' => ['septembre', '2026-09-01→2026-10-01'];
        yield 'two consecutive months' => ['Juillet et Août (haute saison)', '2026-07-01→2026-09-01'];
        yield 'two separate months' => ['Juin et septembre', '2026-06-01→2026-07-01 | 2026-09-01→2026-10-01'];
        yield 'a range and a year' => ['juin à septembre 2027', '2027-06-01→2027-10-01'];
        yield 'a price copied in the label' => ['avril / mai 400 € par semaine', '2026-04-01→2026-06-01'];
        yield 'a two-digit year' => ['septembre 26', '2026-09-01→2026-10-01'];
        yield 'an earlier availability' => ['Septembre 2026 (disponible à partir du 29 août)', '2026-08-29→2026-10-01'];
        yield 'over new year' => ['novembre à février', '2026-11-01→2027-03-01'];
        yield 'abbreviations' => ['Mai/Juin/Sept 2024', '2024-05-01→2024-07-01 | 2024-09-01→2024-10-01'];
        yield 'in German' => ['Juli und August 2027', '2027-07-01→2027-09-01'];
        yield 'in Dutch' => ['juni tot en met september', '2026-06-01→2026-10-01'];
        yield 'in English' => ['June to August', '2026-06-01→2026-09-01'];
        yield 'vague' => ['Mi-juin / 11 juillet 2026', null];
        yield 'a season' => ['hors saison', null];
        yield 'days' => ['du 4 au 11 juillet', null];
    }

    #[DataProvider('labels')]
    public function testMonthLabelsGetTheirDatesFromThePhp(string $label, ?string $expected): void
    {
        $periods = MonthLabel::periods($label, 2026);

        self::assertSame($expected, null === $periods ? null : implode(' | ', array_map(
            static fn (array $p): string => $p['start']->format('Y-m-d').'→'.$p['end']->format('Y-m-d'),
            $periods,
        )));
    }

    public function testAnEquipmentMustBeWrittenAndNotDenied(): void
    {
        self::assertTrue(AmenityEvidence::isWritten(Amenity::AirConditioning, 'Mobilhome tout confort climatisé'));
        self::assertTrue(AmenityEvidence::isWritten(Amenity::OutdoorShower, 'Douches intérieure et extérieure'));
        self::assertTrue(AmenityEvidence::isWritten(Amenity::Terrace, 'Chiens pas acceptés. Grande terrasse couverte'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Wifi, 'Bungalow tout confort'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Television, 'Pas de téléviseur.'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::LinenProvided, 'Linge (draps, serviettes) non fourni'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Bikes, 'local à vélos'));
        self::assertTrue(AmenityEvidence::isWritten(Amenity::Bikes, 'Garage à vélos et vélos à disposition'));
    }

    public function testTheModelAnswerIsProofread(): void
    {
        $text = "Bungalow tout confort, grande terrasse couverte, chauffage.\nJuin et septembre : 700 € la semaine. Du samedi au samedi.\nDisponible du 4 au 11 juillet.";
        $answer = ExtractionReview::repairDates([
            'periods' => [
                ['label' => 'Juin et septembre', 'start' => null, 'end' => null, 'prices' => [['amount' => 700, 'unit' => 'week']], 'minimumNights' => 7, 'saturdayArrival' => true],
                ['label' => 'juin', 'start' => null, 'end' => null, 'prices' => [['amount' => 700, 'unit' => 'stay']], 'minimumNights' => null, 'saturdayArrival' => true],
                ['label' => 'du 4 au 11 juillet', 'start' => '07-04', 'end' => '07-11', 'prices' => [], 'minimumNights' => null, 'saturdayArrival' => true],
            ],
            'unavailable' => [],
            'questions' => ['Le ménage est-il compris ?'],
            'listing' => ['amenities' => ['wifi', 'chauffage', 'terrasse-couverte'], 'otherFeatures' => []],
        ], new \DateTimeImmutable('2026-05-10'));

        $reviewed = ExtractionReview::apply(ListingExtraction::fromArray($answer), $text, new \DateTimeImmutable('2026-05-10'));

        self::assertSame([
            '2026-06-01→2026-07-01 [700/week] min=- samedi',
            '2026-09-01→2026-10-01 [700/week] min=- samedi',
            '2026-06-01→2026-07-01 [700/unknown] min=- samedi',
        ], array_map(static fn ($p): string => $p->key(), $reviewed->periods), 'split, dated, "stay" not written, dates without price dropped');
        self::assertSame(PriceUnit::Unknown, $reviewed->periods[2]->prices[0]->unit);
        self::assertSame([], $reviewed->questions, 'the model\'s questions are not kept');
        self::assertSame([Amenity::Heating, Amenity::CoveredTerrace, Amenity::Terrace], $reviewed->listing?->amenities);
    }

    public function testFloorsRangesDiscountsAndTheBarePriceFieldAreNotRates(): void
    {
        $text = "Bungalow 4-6 personnes. Loue 560-840 euros. Juillet : 1050 € / semaine. Dégressif : 2 950 € les 3 semaines. Hors saison à partir de 350 € la semaine.\nPrix : 630€";
        $period = static fn (string $label, ?string $start, ?string $end, int $amount, string $unit): array => [
            'label' => $label, 'start' => $start, 'end' => $end, 'prices' => [['amount' => $amount, 'unit' => $unit]], 'minimumNights' => null, 'saturdayArrival' => false,
        ];

        $reviewed = ExtractionReview::apply(ListingExtraction::fromArray([
            'periods' => [
                $period('juillet', '2026-07-01', '2026-08-01', 1050, 'week'),
                $period('juillet', '2026-07-01', '2026-08-01', 2950, 'stay'),
                $period('hors saison', null, null, 350, 'week'),
                $period('été', null, null, 560, 'unknown'),
                $period('annonce', null, null, 630, 'unknown'),
            ],
            'unavailable' => [],
            'listing' => ['capacity' => 6, 'amenities' => []],
        ]), $text, new \DateTimeImmutable('2026-05-10'));

        self::assertSame(['2026-07-01→2026-08-01 [1050/week] min=-'], array_map(static fn ($p): string => $p->key(), $reviewed->periods));
        self::assertNull($reviewed->listing?->capacity, '"4-6 personnes" is a range, 6 was a guess');
    }

    public function testTheCapacityIsTheNumberWritten(): void
    {
        $reviewed = ExtractionReview::apply(
            ListingExtraction::fromArray(['periods' => [], 'unavailable' => [], 'listing' => ['capacity' => null, 'amenities' => []]]),
            '6 couchages (3 adultes maximum)',
            new \DateTimeImmutable('2026-05-10'),
        );

        self::assertSame(6, $reviewed->listing?->capacity);
    }

    public function testAUnitMustBeWrittenNextToItsAmount(): void
    {
        $text = 'Juillet : 800 € la semaine et du 20 au 31 août (1200 €). Caution 300 €.';
        $reviewed = $this->review($text, [
            self::period('juillet', '2026-07-01', '2026-08-01', 800, 'week'),
            self::period('du 20 au 31 août', '2026-08-20', '2026-08-31', 1200, 'week'),
        ]);

        self::assertSame(['800/week', '1200/unknown'], $this->prices($reviewed));

        $heading = $this->review("Tarifs à la semaine :\nJuin : 450 €\nJuillet : 650 €", [
            self::period('juin', null, null, 450, 'week'),
        ]);
        self::assertSame(['450/week'], $this->prices($heading), 'a heading gives the unit to the list below');
    }

    public function testAConditionalPriceIsNotARate(): void
    {
        $text = "Mai : 65 €/nuit ou 450 €/semaine ou 400 €/si 2 semaines.\nÉté : 900 € la semaine (850 € à partir de 15 jours).\nJuin : 500 € la semaine à partir du 15 juin.";
        $reviewed = $this->review($text, [
            ['label' => 'mai', 'start' => null, 'end' => null, 'prices' => [['amount' => 65, 'unit' => 'night'], ['amount' => 450, 'unit' => 'week'], ['amount' => 400, 'unit' => 'unknown']], 'minimumNights' => null, 'saturdayArrival' => false],
            ['label' => 'été', 'start' => null, 'end' => null, 'prices' => [['amount' => 900, 'unit' => 'week'], ['amount' => 850, 'unit' => 'week']], 'minimumNights' => null, 'saturdayArrival' => false],
            self::period('juin', null, null, 500, 'week'),
        ]);

        self::assertSame(['65/night', '450/week', '900/week', '500/week'], $this->prices($reviewed));
    }

    public function testTheSurfaceIsTheLivingAreaAndBoilersDoNotHeat(): void
    {
        $text = 'Mobil-home de 32 m2 sur une parcelle de 100 m2. Chauffe-eau gaz. Machine à laver la vaisselle et linge. Douche extérieure.';
        $parcel = $this->reviewListing($text, ['surface' => 100, 'amenities' => ['chauffage']]);
        $living = $this->reviewListing($text, ['surface' => 32, 'amenities' => []]);
        self::assertNotNull($parcel);
        self::assertNotNull($living);

        self::assertNull($parcel->surface);
        self::assertSame(32, $living->surface);
        self::assertNotContains(Amenity::Heating, $parcel->amenities);
        self::assertSame(
            [Amenity::Dishwasher, Amenity::WashingMachine, Amenity::OutdoorShower],
            array_values(array_filter($living->amenities, static fn (Amenity $a): bool => \in_array($a, [Amenity::Dishwasher, Amenity::WashingMachine, Amenity::OutdoorShower], true))),
            'written without doubt: ticked even when the model forgot them',
        );
    }

    public function testOneWrongLineIsDroppedNotTheWholeReading(): void
    {
        [$data, $dropped] = ExtractionReview::dropInvalid([
            'periods' => [
                ['label' => 'hors juillet/août', 'start' => '2026-09-01', 'end' => '2026-06-30', 'prices' => [['amount' => 600, 'unit' => 'week']], 'minimumNights' => 7, 'saturdayArrival' => false],
                ['label' => 'semaine', 'start' => null, 'end' => null, 'prices' => [['amount' => 0, 'unit' => 'week'], ['amount' => 600, 'unit' => 'week']], 'minimumNights' => 0, 'saturdayArrival' => false],
            ],
            'unavailable' => [['start' => '2026-07-01', 'end' => null]],
        ]);

        self::assertSame(['hors juillet/août', 'des dates indisponibles'], $dropped);
        self::assertSame([['amount' => 600, 'unit' => 'week']], $data['periods'][0]['prices']);
        self::assertNull($data['periods'][0]['minimumNights']);
        self::assertSame([], $data['unavailable']);
        ListingExtraction::fromArray($data); // readable now
    }

    public function testRatesOfASeasonAlreadyOverAskAQuestion(): void
    {
        $extraction = ListingExtraction::fromArray(['periods' => [self::period('avril 2024', '2024-04-01', '2024-05-01', 375, 'week')], 'unavailable' => []]);

        self::assertSame([], ExtractionRules::questions($extraction));
        self::assertStringContainsString('2024', ExtractionRules::questions($extraction, new \DateTimeImmutable('2026-05-04'))[0]);
    }

    public function testTheUnitMayOpenTheSentenceAndThePriceFieldIsNotARateOfItsOwn(): void
    {
        $text = "Location semaine Hors saison ( fin été / automne 2026) : 500 euros\nJuin et septembre : 700€ / semaine\nPrix : 700€";
        $reviewed = $this->review($text, [
            self::period('hors saison', null, null, 500, 'week'),
            ['label' => 'juin et septembre', 'start' => null, 'end' => null, 'prices' => [['amount' => 700, 'unit' => 'week']], 'minimumNights' => null, 'saturdayArrival' => false],
            self::period('prix', null, null, 700, 'unknown'),
        ]);

        self::assertSame(['500/week', '700/week', '700/week'], $this->prices($reviewed), 'hors saison, then June and September; the bare "Prix" is dropped');
    }

    public function testAMonthEndIsTheWholeMonthAndATakenDayMustBeWritten(): void
    {
        $reviewed = ExtractionReview::apply(ListingExtraction::fromArray([
            'periods' => [self::period('du 1er juillet au 31 août', '2026-07-01', '2026-08-31', 900, 'week')],
            'unavailable' => [
                ['start' => '2026-07-01', 'end' => '2026-08-31'],
                ['start' => '2026-01-01', 'end' => '2026-08-21'],
            ],
        ]), 'Juillet et août : 900 € la semaine, complet. Libre à partir du 21 août.', new \DateTimeImmutable('2026-05-10'));

        self::assertSame('2026-09-01', $reviewed->periods[0]->end?->format('Y-m-d'));
        self::assertSame(['2026-07-01→2026-09-01'], array_map(static fn ($u): string => $u->key(), $reviewed->unavailable), 'the 1 January start is written nowhere');
    }

    public function testTheCapacityMayFollowItsLabel(): void
    {
        $reviewed = ExtractionReview::apply(
            ListingExtraction::fromArray(['periods' => [], 'unavailable' => [], 'listing' => ['capacity' => 6, 'amenities' => []]]),
            "Grand bungalow, 3 chambres.\nNombre de couchages\t6",
            new \DateTimeImmutable('2026-05-10'),
        );

        self::assertSame(6, $reviewed->listing?->capacity);
    }

    public function testAPlaceNumberBeforeTheCapacityIsNotARange(): void
    {
        $capacity = static fn (string $text): ?int => ExtractionReview::apply(
            ListingExtraction::fromArray(['periods' => [], 'unavailable' => [], 'listing' => ['capacity' => null, 'amenities' => []]]),
            $text,
            new \DateTimeImmutable('2026-05-10'),
        )->listing?->capacity;

        self::assertSame(3, $capacity('Bungalow FLORIDE 32 – 3 couchages (2 adultes maximum)'));
        self::assertNull($capacity('Bungalow 4-6 personnes'));
        self::assertNull($capacity('Nombre de couchages : 2 adultes et 2 enfants'));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function takenDays(): iterable
    {
        yield 'the month only once' => ['Loué du 17 au 31 juillet', '2027-07-17', true];
        yield 'two ranges, one month' => ['Pris du 3 au 10 et du 17 au 24 juillet', '2027-07-03', true];
        yield 'with the days of the week' => ['Loué du samedi 17 au samedi 31 juillet', '2027-07-17', true];
        yield 'the month first, on a rate line' => ['Août : 950 € la semaine (loué du 7 au 21)', '2027-08-07', true];
        yield 'the month first, the next rate right below' => ["Juillet : 820 € (loué du 10 au 24)\nAoût : 950 €", '2027-07-10', true];
        yield 'the month first, in English' => ['August: €880 per week, booked from the 7th to the 21st', '2027-08-07', true];
        yield 'another month in between' => ['Juillet 900 €, août 950 € (loué du 7 au 21)', '2027-07-07', false];
        yield 'the days have their own month' => ['Août 950 €, loué du 7 au 21 juillet', '2027-08-07', false];
        yield 'their own month, in numbers' => ['Août 950 €, loué du 7 au 21/07', '2027-08-07', false];
        yield 'nights, not a day' => ['Août : 950 €, de 7 nuits minimum', '2027-08-07', false];
        yield 'numbers, the month only once' => ['Réservé du 17 au 31/07', '2027-07-17', true];
        yield 'dashes' => ['Complet 17-31 juillet', '2027-07-17', true];
        yield 'English' => ['Booked from 3rd to 17th of July', '2027-07-03', true];
        yield 'English, month first' => ['Booked July 3rd to 17th', '2027-07-03', true];
        yield 'German' => ['Vermietet 3. bis 17. Juli', '2027-07-03', true];
        yield 'German, numbers' => ['Vermietet: 3.7. bis 17.7.', '2027-07-03', true];
        yield 'Dutch' => ['Verhuurd van 3 t/m 17 juli', '2027-07-03', true];
        yield 'made up from "until"' => ['Pas de dispo jusqu\'au 22 août', '2027-07-01', false];
        yield 'another number before the month' => ['2 chambres, juillet 900 €', '2027-07-02', false];
        yield 'a price is not a day' => ['4 pers juin 500 août 900', '2027-08-04', false];
    }

    #[DataProvider('takenDays')]
    public function testATakenRangeIsKeptWhenItsFirstDayIsWritten(string $text, string $start, bool $kept): void
    {
        $reviewed = ExtractionReview::apply(
            ListingExtraction::fromArray(['periods' => [], 'unavailable' => [['start' => $start, 'end' => '2027-08-28']]]),
            $text,
            new \DateTimeImmutable('2027-01-02'),
        );

        self::assertCount($kept ? 1 : 0, $reviewed->unavailable);
    }

    /**
     * @return iterable<string, array{string, list<bool>}>
     */
    public static function saturdays(): iterable
    {
        yield 'next to one price' => ["Juin : 420 €\nJuillet : 980 €, du samedi au samedi uniquement\nSeptembre : 450 €", [false, true, false]];
        yield 'next to some months' => ["juin 420 juil 980 sept 450 la sem\nen juillet aout que a la semaine du sam au sam", [false, true, false]];
        yield 'on its own: the whole listing' => ["Juin : 420 €\nJuillet : 980 €\nSeptembre : 450 €\nDu samedi au samedi.", [true, true, true]];
        yield 'an exception: left to the model' => ["Juin : 420 €\nJuillet : 980 €\nSeptembre : 450 €\nDu samedi au samedi, sauf en juin", [true, true, true]];
        yield 'next to a deposit: not about that price' => ["Juin : 420 €\nJuillet : 980 €\nSeptembre : 450 €\nDu samedi au samedi, caution 420 €", [true, true, true]];
        yield 'written nowhere' => ["Juin : 420 €\nJuillet : 980 €\nSeptembre : 450 €", [false, false, false]];
    }

    /**
     * @param list<bool> $expected
     */
    #[DataProvider('saturdays')]
    public function testSaturdayToSaturdayOnlyBindsWhatItIsWrittenFor(string $text, array $expected): void
    {
        $periods = [
            ['saturdayArrival' => true] + self::period('juin', '2027-06-01', '2027-07-01', 420, 'unknown'),
            ['saturdayArrival' => true] + self::period('juillet', '2027-07-01', '2027-08-01', 980, 'unknown'),
            ['saturdayArrival' => true] + self::period('septembre', '2027-09-01', '2027-10-01', 450, 'unknown'),
        ];

        self::assertSame($expected, array_map(static fn ($p): bool => $p->saturdayArrival, $this->review($text, $periods)->periods));
    }

    public function testAGermanListingKeepsItsUnitsCapacityAndEquipment(): void
    {
        $text = <<<'TEXT'
            Gemütlicher Bungalow im CHM Montalivet für 5 Personen, 2 Schlafzimmer, 45 m².
            Vorsaison 1.5. – 26.6.: 65 € pro Nacht, mindestens 5 Nächte
            Hauptsaison 26.6. – 28.8.: 1.150 € pro Woche, Anreise samstags
            Ausstattung: Klimaanlage, WLAN, Spülmaschine, Waschmaschine, Grill, überdachte Terrasse. Kein Backofen.
            TEXT;
        $reviewed = ExtractionReview::apply(ListingExtraction::fromArray([
            'periods' => [
                ['minimumNights' => 5, 'saturdayArrival' => true] + self::period('Vorsaison', '2027-05-01', '2027-06-26', 65, 'night'),
                ['saturdayArrival' => true] + self::period('Hauptsaison', '2027-06-26', '2027-08-28', 1150, 'week'),
            ],
            'unavailable' => [],
            'listing' => ['capacity' => 5, 'surface' => 45, 'amenities' => ['climatisation', 'wifi', 'four', 'barbecue', 'terrasse-couverte']],
        ]), $text, new \DateTimeImmutable('2027-01-02'));

        self::assertSame(
            ['2027-05-01→2027-06-26 [65/night] min=5', '2027-06-26→2027-08-28 [1150/week] min=- samedi'],
            array_map(static fn ($p): string => $p->key(), $reviewed->periods),
        );
        self::assertSame([5, 45], [$reviewed->listing?->capacity, $reviewed->listing?->surface]);
        self::assertEqualsCanonicalizing(
            [Amenity::AirConditioning, Amenity::Wifi, Amenity::Barbecue, Amenity::CoveredTerrace, Amenity::Terrace, Amenity::Dishwasher, Amenity::WashingMachine],
            $reviewed->listing?->amenities,
            'the two machines were forgotten by the model, the oven is denied by the text',
        );
    }

    public function testAnEndOnTheLastDayOfTheMonthIsADepartureWhenTheWeeksAreWhole(): void
    {
        $text = 'Du 17 au 31 juillet : 890 € la semaine. Du 10 juillet au 31 août : 700 € la semaine. Loué du 3 au 31 juillet.';
        $reviewed = ExtractionReview::apply(ListingExtraction::fromArray([
            'periods' => [
                self::period('du 17 au 31 juillet', '2027-07-17', '2027-07-31', 890, 'week'),
                self::period('du 10 juillet au 31 août', '2027-07-10', '2027-08-31', 700, 'week'),
            ],
            'unavailable' => [['start' => '2027-07-03', 'end' => '2027-07-31']],
        ]), $text, new \DateTimeImmutable('2027-01-02'));

        self::assertSame(['2027-07-31', '2027-09-01'], array_map(static fn ($p): ?string => $p->end?->format('Y-m-d'), $reviewed->periods));
        self::assertSame(['2027-07-03→2027-07-31'], array_map(static fn ($u): string => $u->key(), $reviewed->unavailable));
    }

    public function testASpreadIsNoRateAndADiscountStopsAtItsLine(): void
    {
        $text = "700 € en pleine saison\nde 350€ à 600€ selon autres périodes\nTarifs (prix dégressifs à partir de 3 semaines) :\n– 620 euros Juillet-Août";
        $reviewed = $this->review($text, [
            self::period('pleine saison', null, null, 700, 'unknown'),
            ['label' => 'autres périodes', 'start' => null, 'end' => null, 'prices' => [['amount' => 350, 'unit' => 'unknown'], ['amount' => 600, 'unit' => 'unknown']], 'minimumNights' => null, 'saturdayArrival' => false],
            self::period('Juillet-Août', null, null, 620, 'unknown'),
        ]);

        self::assertSame(['700/unknown', '620/unknown'], $this->prices($reviewed));
        self::assertSame(['500/week', '700/week'], $this->prices($this->review('Juin 500 € la semaine et 700 € la semaine en juillet', [
            self::period('juin', null, null, 500, 'week'), self::period('juillet', null, null, 700, 'week'),
        ])), 'two rates joined by "et" are no spread');
    }

    public function testASeasonWithTheSamePriceAsAnotherIsKept(): void
    {
        $reviewed = $this->review("Printemps 450€ / Semaine\nSEPTEMBRE 450€ / Semaine", [
            self::period('Printemps', null, null, 450, 'week'),
            self::period('SEPTEMBRE', null, null, 450, 'week'),
        ]);

        self::assertCount(2, $reviewed->periods);
    }

    public function testWhatTheModelLeftEmptyIsReadWhenWritten(): void
    {
        $read = fn (string $text): ?\App\Service\ListingImport\ExtractedListing => $this->reviewListing($text, ['capacity' => null, 'bedrooms' => null, 'amenities' => []]);

        self::assertSame(6, $read('Bungalow familial 6 couchages. 1 chambre avec lit double, 1 chambre (4 couchages)')?->capacity, 'the whole, then its parts');
        self::assertNull($read('Bungalow 4 personnes, 6 personnes en dépannage')?->capacity);
        self::assertSame(2, $read('Chambre principale : lit 140. Deuxième chambre : deux lits de 80')?->bedrooms);
        self::assertSame(3, $read('Mobil-home 3 chambres')?->bedrooms);
        self::assertSame(35, $read('Bungalow PMR 35 m2 de 2022')?->surface);
        self::assertNull($read('Parcelle de 90 m², terrasse couverte de 16 m²')?->surface);
        self::assertNull($read('Bungalow de 35 m² avec une terrasse de 16 m²')?->surface, 'two surfaces: the owner chooses');
        self::assertSame(2, $read('Zwei Terrassen, 2 Schlafzimmer, Küche')?->bedrooms);
        self::assertNull($read('Une chambre parentale et 2 chambres enfants')?->bedrooms);
        self::assertNull($read('2 chambres enfants et une chambre parentale')?->bedrooms);
        self::assertNull($read('1 chambre avec un lit double')?->bedrooms);
        self::assertNull($read('2 chambres avec lit 160, 1 chambre 2 lits 90')?->bedrooms, 'three, not two');
        self::assertSame(3, $read('3 chambres : 1 chambre lit double, 1 chambre lit simple, 1 chambre lits superposés')?->bedrooms);
        self::assertNull($read('1 chambre avec lit double, 1 chambre avec lits superposés')?->bedrooms, 'to be counted by the owner');
        self::assertSame([Amenity::OutdoorShower, Amenity::Television, Amenity::Oven, Amenity::CoffeeMaker], $read('Douche de jardin, four, TV et Senseo')?->amenities);
    }

    public function testAnEquipmentToRentIsNotIncluded(): void
    {
        self::assertTrue(AmenityEvidence::isWritten(Amenity::Bikes, 'Table terrasse, 2Vélos'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Bikes, '3 vélos à la location (20€/semaine et par vélo)'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::AirConditioning, 'Climatisation en option'));
        self::assertTrue(AmenityEvidence::isWritten(Amenity::AirConditioning, 'Bungalow climatisé en location'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Oven, 'four micro-ondes'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Oven, 'Mobile home for four people, four single beds, sleeps four.'));
        self::assertTrue(AmenityEvidence::isWritten(Amenity::Oven, 'lave-vaisselle four, micro-onde'));
    }

    public function testAnEquipmentIsNotTickedFromALookalike(): void
    {
        self::assertTrue(AmenityEvidence::isCertain(Amenity::Parking, 'place pour 1 voiture'));
        self::assertFalse(AmenityEvidence::isCertain(Amenity::Parking, 'parking à l\'entrée du domaine'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Barbecue, 'micro-ondes, grill, four'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Dishwasher, 'no dishwasher'));
        self::assertTrue(AmenityEvidence::isWritten(Amenity::AirConditioning, 'Bungalow no 12, clim'));
        self::assertFalse(AmenityEvidence::isWritten(Amenity::Bikes, 'bike storage'));
    }

    /**
     * @param list<array<string, mixed>> $periods
     */
    private function review(string $text, array $periods): ListingExtraction
    {
        return ExtractionReview::apply(ListingExtraction::fromArray(['periods' => $periods, 'unavailable' => []]), $text, new \DateTimeImmutable('2026-05-10'));
    }

    /**
     * @param array<string, mixed> $listing
     */
    private function reviewListing(string $text, array $listing): ?\App\Service\ListingImport\ExtractedListing
    {
        return ExtractionReview::apply(ListingExtraction::fromArray(['periods' => [], 'unavailable' => [], 'listing' => $listing]), $text, new \DateTimeImmutable('2026-05-10'))->listing;
    }

    /**
     * @return list<string>
     */
    private function prices(ListingExtraction $extraction): array
    {
        $keys = [];
        foreach ($extraction->periods as $period) {
            foreach ($period->prices as $price) {
                $keys[] = $price->key();
            }
        }

        return $keys;
    }

    /**
     * @return array<string, mixed>
     */
    private static function period(string $label, ?string $start, ?string $end, int $amount, string $unit): array
    {
        return ['label' => $label, 'start' => $start, 'end' => $end, 'prices' => [['amount' => $amount, 'unit' => $unit]], 'minimumNights' => null, 'saturdayArrival' => false];
    }
}

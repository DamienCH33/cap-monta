<?php

declare(strict_types=1);

namespace App\Service\ListingImport;

use App\Enum\Amenity;
use App\Enum\PriceUnit;

/**
 * The PHP proofreads the model's answer before the owner sees it. Everything here is a rule
 * that can be checked for sure, so it is done in code rather than asked to the model
 * (evaluation of 23/09: the model read prices well and got these wrong):
 *
 * - a label made only of months gets its dates from MonthLabel, and "juin et septembre" becomes
 *   two periods;
 * - a unit the text never mentions ("stay" with no stay price anywhere) becomes unknown;
 * - "7 nights minimum" on a Saturday-to-Saturday rental says nothing more: dropped;
 * - the same rate read twice (the title repeats the body) is kept once, and dates without any
 *   price ("Disponibilités : du 18 au 25 juillet") are not a rate: dropped;
 * - an equipment the text does not name is unticked (AmenityEvidence); one the model filed
 *   under "other features" although it is in the list ("grande terrasse") is ticked;
 * - a covered terrace is a terrace;
 * - a price the text only gives as a floor, a range or a discount ("à partir de 350 €",
 *   "560-840 €", "dégressif : 2 950 € les 3 semaines") is not a rate, and a price with neither dates nor unit cannot
 *   become one: both dropped;
 * - "de 350 à 600 €" is a range too, and "prix dégressifs" says nothing of the next line;
 * - the capacity is the number written before "personnes" or "couchages", never a guess;
 * - "du samedi au samedi" written for one period or some months does not bind the others.
 *
 * Owners also paste listings in English, German or Dutch: the same words are known in the four
 * languages of the site (02/01/2027: a German listing lost its units, equipment and capacity).
 */
final class ExtractionReview
{
    /** What the owner is told about a line that was not understood ("« … » n'a pas pu être lu"). */
    public const array UNREAD = ['period' => 'une période', 'dates' => 'des dates indisponibles'];

    /**
     * Before the checks of ListingExtraction::fromArray(): a date written "07-01" (no year) is
     * completed with the publication year instead of failing the whole import.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    public static function repairDates(array $data, \DateTimeImmutable $publishedAt): array
    {
        $repair = static fn (mixed $date): mixed => \is_string($date) && 1 === preg_match('/^\d\d-\d\d$/', $date)
            ? $publishedAt->format('Y').'-'.$date
            : $date;

        foreach (['periods', 'unavailable'] as $list) {
            if (!\is_array($data[$list] ?? null)) {
                continue;
            }
            foreach ($data[$list] as $i => $item) {
                if (\is_array($item)) {
                    $item['start'] = $repair($item['start'] ?? null);
                    $item['end'] = $repair($item['end'] ?? null);
                    $data[$list][$i] = $item;
                }
            }
        }

        return $data;
    }

    /** A heading that gives the unit of the whole list below it. */
    private const array UNIT_HEADINGS = [
        'week' => '/ (?:(?:tarifs?|prix|location|loyers?) (?:\\w+ ){0,2}(?:(?:a la|par|a|en) )?semaines?|(?:preise?|prices?|rates?|prijs|prijzen) (?:\\w+ ){0,2}(?:pro|je|per) (?:woche|week)) /',
        'night' => '/ (?:(?:tarifs?|prix|location|loyers?) (?:\\w+ ){0,2}(?:(?:a la|par|a|en) )?nuits?|(?:preise?|prices?|rates?|prijs|prijzen) (?:\\w+ ){0,2}(?:pro|je|per) (?:nacht|night)) /',
    ];

    /** Words that must be written next to the amount for a unit to be believed. */
    private const array UNIT_WORDS = [
        'week' => '/ (?:semaines?|sem|hebdo\w*|wochen?|wochentlich|weeks?|weekly|weken) /',
        'night' => '/ (?:nuits?|nuitees?|nacht|nachte|nachten|nights?|nightly) /',
        'stay' => '/ (?:(?:pour|les) \d+ (?:semaines|nuits|jours)|quinzaine|au total|par sejour|le sejour complet|tout le sejour'
            .'|(?:fur|for|voor) \d+ (?:wochen|nachte|tage|weeks|nights|days|weken|nachten|dagen)|insgesamt|in total|in totaal) /',
    ];

    /**
     * Before ListingExtraction::fromArray(), which refuses any wrong item: one wrong line must not
     * throw away the whole reading (24/09, a real listing: one price "0" and the owner got
     * nothing at all). A price that is not a positive whole number is dropped (0 is never a
     * price); a period or a date range that cannot exist (end before start, unreadable date) is
     * dropped and returned, so that the owner is told a line was not understood.
     *
     * @param array<mixed> $data
     *
     * @return array{0: array<mixed>, 1: list<string>} the data kept, and the labels dropped
     */
    public static function dropInvalid(array $data): array
    {
        $dropped = [];

        if (\is_array($data['periods'] ?? null)) {
            $periods = [];
            foreach ($data['periods'] as $period) {
                if (!\is_array($period)) {
                    continue;
                }
                if (\is_array($period['prices'] ?? null)) {
                    $period['prices'] = array_values(array_filter(
                        $period['prices'],
                        static fn (mixed $price): bool => \is_array($price) && \is_int($price['amount'] ?? null) && $price['amount'] > 0,
                    ));
                }
                if (\is_int($period['minimumNights'] ?? null) && $period['minimumNights'] < 1) {
                    $period['minimumNights'] = null;
                }
                try {
                    ExtractedPeriod::fromArray($period);
                    $periods[] = $period;
                } catch (InvalidExtractionException) {
                    $dropped[] = \is_string($period['label'] ?? null) && '' !== trim($period['label']) ? trim($period['label']) : self::UNREAD['period'];
                }
            }
            $data['periods'] = $periods;
        }

        if (\is_array($data['unavailable'] ?? null)) {
            $ranges = [];
            foreach ($data['unavailable'] as $range) {
                try {
                    ExtractedUnavailability::fromArray(\is_array($range) ? $range : []);
                    $ranges[] = $range;
                } catch (InvalidExtractionException) {
                    $dropped[] = self::UNREAD['dates'];
                }
            }
            $data['unavailable'] = $ranges;
        }

        return [$data, array_values(array_unique($dropped))];
    }

    public static function apply(ListingExtraction $extraction, string $text, \DateTimeImmutable $publishedAt): ListingExtraction
    {
        $words = AmenityEvidence::words($text);
        $amounts = self::amountWords($text);
        $lines = self::amountWords($text, lineBreaks: true);
        $saturdays = self::saturdayRentals($extraction->periods, $text);
        $periods = [];
        foreach ($extraction->periods as $i => $period) {
            $prices = array_values(array_filter(
                array_map(static fn (ExtractedPrice $price): ExtractedPrice => self::checkedUnit($price, $words, $amounts), $period->prices),
                static fn (ExtractedPrice $price): bool => !self::isOnlyFloorOrDiscount($price->amount, $lines),
            ));
            $period = new ExtractedPeriod($period->label, $period->start, $period->end, $prices, $period->minimumNights, $period->saturdayArrival && $saturdays[$i]);
            // A label without a year takes the one the model read ("Disponibilités 2027 : juin").
            $year = (int) ($period->start ?? $period->end ?? $publishedAt)->format('Y');
            foreach (self::datedFromLabel($period, $year) as $dated) {
                $periods[] = $dated;
            }
        }

        return new ListingExtraction(
            array_map(self::wholeMonth(...), self::withoutDuplicates($periods, $amounts)),
            array_values(array_map(
                static fn (ExtractedUnavailability $range): ExtractedUnavailability => new ExtractedUnavailability($range->start, self::monthEnd($range->end, $range->start)),
                array_filter($extraction->unavailable, static fn (ExtractedUnavailability $range): bool => self::isWrittenDay($range->start, $text)),
            )),
            [], // the questions are the PHP's (ExtractionRules), asked after this review
            null === $extraction->listing ? null : self::checkedListing($extraction->listing, $text),
        );
    }

    /**
     * An end on the last day of a month means the whole month: "au 31 août", "fin août",
     * "juillet et août" all end on 1 September. Owners and the model write it both ways; the one
     * night of difference is not worth a wrong reading (evaluation of 24/09: 6 failures out of 30
     * on this day alone).
     *
     * Not when the dates already make whole weeks: "du 17 au 31 juillet" leaves on the 31st.
     */
    public static function monthEnd(\DateTimeImmutable $end, ?\DateTimeImmutable $start = null): \DateTimeImmutable
    {
        $wholeWeeks = null !== $start && $start < $end && '1' !== $start->format('j') && 0 === (int) $start->diff($end)->days % 7;

        return !$wholeWeeks && $end->format('j') === $end->format('t') ? $end->modify('+1 day') : $end;
    }

    public static function wholeMonth(ExtractedPeriod $period): ExtractedPeriod
    {
        return null === $period->end ? $period : new ExtractedPeriod(
            $period->label, $period->start, self::monthEnd($period->end, $period->start), $period->prices, $period->minimumNights, $period->saturdayArrival,
        );
    }

    /** Words that may stand between two days of the same month: "du 3 au 10 et du 17 au 24 juillet". */
    private const array BETWEEN_DAYS = [
        'a', 'au', 'et', 'ou', 'puis', 'du', 'de', 'le', 'les', 'inclus',
        'to', 'till', 'until', 'and', 'of', 'the', 'from', 'bis', 'und', 'vom', 'der', 'den', 'tot', 'en', 'van', 't', 'm',
        'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche', 'sam', 'dim',
        'saturday', 'sunday', 'samstag', 'sonntag', 'zaterdag', 'zondag',
    ];

    /**
     * The first day of a taken range must be written: "18/07", "18 juillet", "du 18 au 25 juillet"
     * (the month only comes with the last day), or the month itself for the 1st ("juillet
     * complet"). The model sometimes makes one up for "pas de dispo jusqu'au 22 août" or "libre à
     * partir du 21 août" (24/09: from 1 January). Dropped then, and the owner is told.
     */
    private static function isWrittenDay(\DateTimeImmutable $day, string $text): bool
    {
        $words = MonthLabel::fold($text);
        $d = (int) $day->format('j');
        $m = (int) $day->format('n');
        $names = implode('|', MonthLabel::namesOf($m));
        $ordinal = '(?:er|e|st|nd|rd|th)?';
        $sameMonth = self::sameMonth($ordinal);

        return 1 === preg_match(\sprintf('~(?<!\d)0?%d\s*[/.-]\s*0?%d(?!\d)~', $d, $m), $words)
            || 1 === preg_match(\sprintf('~(?<!\d)0?%d(?!\d)%s(?![a-z])%s\b(?:%s)\b~', $d, $ordinal, $sameMonth, $names), $words)
            || 1 === preg_match(\sprintf('~(?<!\d)0?%d(?!\d)%s(?![a-z])%s(?<!\d)\d{1,2}\s*[/.]\s*0?%d(?!\d)~', $d, $ordinal, $sameMonth, $m), $words)
            || 1 === preg_match(\sprintf('~\b(?:%s)\s+(?:the\s+)?0?%d(?!\d)~', $names, $d), $words)
            || (1 === $d && 1 === preg_match(\sprintf('~\b(?:%s)\b~', $names), $words))
            || self::isWrittenAfterItsMonth($d, $names, $ordinal, $words);
    }

    /**
     * "Août : 950 € la semaine (loué du 7 au 21)": the month opens the line, and the two days have
     * none of their own: a month on the next line is the next rate's. Only between two days:
     * "août, 7 nuits minimum" is not the 7th.
     */
    private static function isWrittenAfterItsMonth(int $day, string $names, string $ordinal, string $words): bool
    {
        $any = '(?:'.implode('|', array_merge(...array_map(MonthLabel::namesOf(...), range(1, 12)))).')';

        return 1 === preg_match(\sprintf(
            '~\b(?:%s)\b(?:(?!\b%s\b)[^\n])*\b(?:du|de|from|vom|van)\s+(?:the\s+)?0?%d%s\s*(?:au|a|to|till|until|bis|tot|[-–—])\s*(?:the\s+)?\d{1,2}(?!\d)%s(?!\s*[/.]\s*\d)(?![^\w\n]{0,3}(?:de\s+|of\s+)?\b%s\b)~u',
            $names, $any, $day, $ordinal, $ordinal, $any,
        ), $words);
    }

    /** What may stand between a day and the month it shares with the next days (regular expression). */
    public static function sameMonth(string $ordinal): string
    {
        return \sprintf('(?:[^a-z\d\n]|(?:%s)(?![a-z])|\d{1,2}(?!\d)%s(?![a-z]))*', implode('|', self::BETWEEN_DAYS), $ordinal);
    }

    private const string SATURDAY = '/ (?:samedis?|sam|samstags?|sonnabends?|saturdays?|zaterdags?) /';

    /**
     * Which periods "du samedi au samedi" is about. Written in the sentence of a price ("du 10
     * juillet au 21 août : 980 € la semaine, du samedi au samedi"), it is about that price; next to
     * months ("en juillet août, du samedi au samedi"), about those months; on its own, about
     * the whole listing; nowhere, about nothing.
     *
     * @param list<ExtractedPeriod> $periods
     *
     * @return list<bool>
     */
    private static function saturdayRentals(array $periods, string $text): array
    {
        $all = array_map(static fn (): bool => true, $periods);
        $bound = array_map(static fn (): bool => false, $periods);

        foreach ((array) preg_split('/[\n!?;]|\.(?=\s)/', MonthLabel::fold($text)) as $sentence) {
            $words = self::amountWords((string) $sentence);
            if (1 !== preg_match(self::SATURDAY, $words)) {
                continue;
            }
            // "du samedi au samedi, sauf en juin", a deposit next to it: too subtle, the model's word.
            $subtle = 1 === preg_match('/ (?:sauf|hormis|hors(?! saison)|except|ausser|behalve) /', $words);
            $deposit = 1 === preg_match('/ (?:caution|acompte|arrhes|menage|deposit|cleaning|kaution|endreinigung|borg|schoonmaak) /', $words);

            $named = $deposit ? [] : array_filter($periods, static fn (ExtractedPeriod $period): bool => [] !== array_filter(
                $period->prices,
                static fn (ExtractedPrice $price): bool => str_contains($words, ' '.$price->amount.' '),
            ));
            if ([] === $named) {
                $named = array_filter($periods, static fn (ExtractedPeriod $period): bool => self::isInMonthsOf($period, $words));
            }
            if ($subtle || [] === $named) {
                return $all;
            }
            foreach (array_keys($named) as $i) {
                $bound[$i] = true;
            }
        }

        return array_values($bound);
    }

    /** Does the period share a day with a month named in the sentence? */
    private static function isInMonthsOf(ExtractedPeriod $period, string $words): bool
    {
        if (null === $period->start || null === $period->end) {
            return false;
        }
        $last = $period->end->modify('-1 day');
        for ($month = $period->start->modify('first day of this month'); $month <= $last; $month = $month->modify('+1 month')) {
            if (1 === preg_match('/ (?:'.implode('|', MonthLabel::namesOf((int) $month->format('n'))).') /', $words)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<ExtractedPeriod>
     */
    private static function datedFromLabel(ExtractedPeriod $period, int $year): array
    {
        $minimumNights = $period->saturdayArrival && 7 === $period->minimumNights ? null : $period->minimumNights;
        $months = MonthLabel::periods($period->label, $year);

        if (null === $months) {
            return [new ExtractedPeriod($period->label, $period->start, $period->end, $period->prices, $minimumNights, $period->saturdayArrival)];
        }

        return array_map(
            static fn (array $run): ExtractedPeriod => new ExtractedPeriod(
                1 === \count($months) ? $period->label : $run['label'],
                $run['start'],
                $run['end'],
                $period->prices,
                $minimumNights,
                $period->saturdayArrival,
            ),
            $months,
        );
    }

    /**
     * A period without a price is not a rate; one that repeats another (the same prices, without
     * dates) adds nothing; a price only found in the site's "Prix :" field, without dates or
     * unit, cannot be placed anywhere.
     *
     * @param list<ExtractedPeriod> $periods
     *
     * @return list<ExtractedPeriod>
     */
    private static function withoutDuplicates(array $periods, string $amounts): array
    {
        $dated = static fn (ExtractedPeriod $period): bool => null !== $period->start || null !== $period->end;
        $prices = static function (ExtractedPeriod $period): string {
            $keys = array_map(static fn (ExtractedPrice $price): string => $price->key(), $period->prices);
            sort($keys);

            return implode(',', $keys);
        };
        // "Prix : 700 €" (no unit) repeats "Juin : 700 € / semaine": the same amounts. Not when the
        // undated one has its own unit ("hors saison 400 € la semaine" is a rate of its own).
        $unitless = static fn (ExtractedPeriod $period): bool => [] === array_filter($period->prices, static fn (ExtractedPrice $price): bool => PriceUnit::Unknown !== $price->unit);
        $amountsOf = static function (ExtractedPeriod $period): string {
            $amounts = array_map(static fn (ExtractedPrice $price): int => $price->amount, $period->prices);
            sort($amounts);

            return implode(',', $amounts);
        };
        $kept = [];
        $seen = [];

        foreach ($periods as $i => $period) {
            // "Prix : 630 €" and nothing else: no dates, no unit, not even a line of the text.
            $priceFieldOnly = [] === array_filter(
                $period->prices,
                static fn (ExtractedPrice $price): bool => PriceUnit::Unknown !== $price->unit || !self::onlyInPriceField($price->amount, $amounts),
            );
            if ([] === $period->prices || isset($seen[$period->key()]) || (!$dated($period) && $priceFieldOnly)) {
                continue;
            }
            foreach (self::isSeasonOfItsOwn($period, $periods, $amounts) ? [] : $periods as $j => $other) {
                if ($i !== $j && !$dated($period) && $dated($other)
                    && ($prices($period) === $prices($other) || ($unitless($period) && $amountsOf($period) === $amountsOf($other)))) {
                    continue 2;
                }
            }
            $kept[] = $period;
            $seen[$period->key()] = true;
        }

        return $kept;
    }

    /**
     * "Printemps 450 € … Septembre 450 €": the same price written twice, for two seasons. Not a
     * repeat then, unlike the title of the listing or the "Prix :" field of the site.
     *
     * @param list<ExtractedPeriod> $periods
     */
    private static function isSeasonOfItsOwn(ExtractedPeriod $period, array $periods, string $amounts): bool
    {
        $label = AmenityEvidence::words($period->label);
        if (1 !== preg_match('/ (?:\w*(?:saison|season|seizoen)|printemps|ete|automne|hiver|vacances|paques|spring|summer|autumn|winter|easter|fruhling|sommer|herbst|ostern|lente|zomer|herfst|pasen) /', $label)) {
            return false;
        }

        foreach ($period->prices as $price) {
            $same = array_filter($periods, static fn (ExtractedPeriod $other): bool => [] !== array_filter($other->prices, static fn (ExtractedPrice $p): bool => $p->amount === $price->amount));
            if (preg_match_all('/(?<!prix )(?<= )'.$price->amount.'(?= )/', $amounts) < \count($same)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Words just after an amount that make it a conditional price, not a rate: "400 € si 2
     * semaines", "850 € à partir de 15 jours", "au-delà de 3 semaines". Not "à partir du 15
     * juin" (a date: the rate starts then) nor "pour 2 semaines" (a stay price).
     */
    private const string CONDITIONAL_AFTER = '/^ (?:(?:euros?|eur) )?(?:si \\d|a partir de \\d+ (?:jours?|nuits?|semaines?)|au dela d)/';

    /** Words just before an amount that make it a floor or a discount, not a rate. */
    private const string FLOOR_OR_DISCOUNT = '/(?:\\b(?:ab|from|vanaf)|\\ba partir de(?: \\w+)?|\\bdes(?: \\w+)?|\\b(?:degressi\\w*|remises?|reductions?)(?: \\w+){0,5})$/';

    /** "de 350 € à 600 €", "entre 350 et 600": two bounds, no rate. "%1$s" is either of them. */
    private const string SPREAD = '/ (?:de|entre|from|between|von|zwischen|van|tussen) (?:(%1$s) (?:euros? |eur )?(?:a|et|to|and|bis|und|tot|en) \d{2,4}|\d{2,4} (?:euros? |eur )?(?:a|et|to|and|bis|und|tot|en) (%1$s))(?= )/';

    /**
     * The text for amounts: lower case, no accents, "2 950" and "1.000" glued back together. With
     * "|" between lines when a word must not reach the next one ("prix dégressifs : ⏎ 600 €").
     */
    private static function amountWords(string $text, bool $lineBreaks = false): string
    {
        // Not after a date: "11/07 700 €" is the 11th of July, then 700 €.
        $text = (string) preg_replace('/(?<![\d\/])(\d{1,3})[ .\x{202F}\x{A0}](\d{3})\b/u', '$1$2', MonthLabel::fold($text));

        return ' '.trim((string) preg_replace('/[^a-z0-9|]+/', ' ', str_replace(['|', "\n"], [' ', $lineBreaks ? ' | ' : ' '], $text))).' ';
    }

    /**
     * True when every time the amount is written it is a floor or a discount. "Prix : 350 €"
     * (the price field of the site, a copy of the lowest price) counts for nothing either way.
     */
    private static function isOnlyFloorOrDiscount(int $amount, string $amounts): bool
    {
        preg_match_all(\sprintf(self::SPREAD, $amount), $amounts, $spreads, \PREG_OFFSET_CAPTURE);
        $bounds = array_column([...$spreads[1], ...$spreads[2]], 1);
        $marked = false;
        preg_match_all('/(?<= )'.$amount.'(?= )/', $amounts, $found, \PREG_OFFSET_CAPTURE);

        foreach ($found[0] as [, $offset]) {
            $before = implode(' ', \array_slice(explode(' ', trim(substr($amounts, 0, $offset))), -6));
            $rest = substr($amounts, $offset + \strlen((string) $amount));
            $after = strtok($rest, ' ');
            if (\in_array($offset, $bounds, true)
                || 1 === preg_match(self::FLOOR_OR_DISCOUNT, $before)
                || 1 === preg_match(self::CONDITIONAL_AFTER, $rest)
                || self::isOtherBound(strrchr(' '.$before, ' '), $amount, lower: true)
                || self::isOtherBound(false === $after ? '' : $after, $amount, lower: false)) {
                $marked = true;
            } elseif (!str_ends_with(rtrim($before, ' |'), 'prix')) {
                return false;
            }
        }

        return $marked;
    }

    /**
     * "560-840 €": a number right next to the amount, of the same kind (not a year, not a day),
     * makes it one bound of a range.
     */
    private static function isOtherBound(string|false $word, int $amount, bool $lower): bool
    {
        $word = trim((string) $word);
        if (1 !== preg_match('/^\d+$/', $word) || (int) $word < 50 || (int) $word >= 2000 || (int) $word === $amount) {
            return false;
        }

        // A range is written low to high ("560-840 €"). "900 € (850 € au-delà de 15 jours)" is
        // a rate followed by a cheaper one, not a range.
        return $lower ? (int) $word < $amount : (int) $word > $amount;
    }

    private static function onlyInPriceField(int $amount, string $amounts): bool
    {
        return 0 === preg_match('/(?<!prix )(?<= )'.$amount.'(?= )/', $amounts);
    }

    /**
     * A unit is believed when it is written next to the amount: in the four words after it
     * ("650 € la semaine", "375 €/sem"), or in the six before it without another price in between
     * ("la semaine : 650 €"), or in a heading that sets it for the whole list ("Tarifs à la
     * semaine :"). Written somewhere else in the text is not enough: in "800 € la semaine et du
     * 20 au 31 août (1200 €)", 1200 has no unit.
     */
    private static function checkedUnit(ExtractedPrice $price, string $words, string $amounts): ExtractedPrice
    {
        $pattern = self::UNIT_WORDS[$price->unit->value] ?? null;
        if (null === $pattern) {
            return $price;
        }

        $unknown = new ExtractedPrice($price->amount, PriceUnit::Unknown);
        if (1 !== preg_match($pattern, $words)) {
            return $unknown;
        }
        if (1 === preg_match(self::UNIT_HEADINGS[$price->unit->value] ?? '/(?!)/', $words)) {
            return $price;
        }

        preg_match_all('/(?<= )'.$price->amount.'(?= )/', $amounts, $found, \PREG_OFFSET_CAPTURE);
        if ([] === $found[0]) {
            return $price; // not found as such (glued to something): no local check possible
        }

        foreach ($found[0] as [, $offset]) {
            $after = \array_slice(explode(' ', trim(substr($amounts, $offset + \strlen((string) $price->amount)))), 0, 4);
            $before = [];
            foreach (array_reverse(\array_slice(explode(' ', trim(substr($amounts, 0, $offset))), -6)) as $word) {
                if (self::isOtherPrice($word)) {
                    break;
                }
                array_unshift($before, $word);
            }
            if (1 === preg_match($pattern, ' '.implode(' ', $after).' ') || 1 === preg_match($pattern, ' '.implode(' ', $before).' ')) {
                return $price;
            }
        }

        return $unknown;
    }

    /** A number that looks like another price (not a day, not a year): the unit before it is its own. */
    private static function isOtherPrice(string $word): bool
    {
        return 1 === preg_match('/^\d+$/', $word) && (int) $word >= 50 && !((int) $word >= 2000 && (int) $word <= 2100);
    }

    private static function checkedListing(ExtractedListing $listing, string $text): ExtractedListing
    {
        $amenities = array_values(array_filter(
            $listing->amenities,
            static fn (Amenity $amenity): bool => AmenityEvidence::isWritten($amenity, $text),
        ));

        // Filed under "other features" but in the list: ticked, if the listing itself says so.
        foreach (Amenity::cases() as $amenity) {
            if (\in_array($amenity, $amenities, true)) {
                continue;
            }
            foreach ($listing->otherFeatures as $feature) {
                if (AmenityEvidence::isWritten($amenity, $feature) && AmenityEvidence::isWritten($amenity, $text)) {
                    $amenities[] = $amenity;
                    break;
                }
            }
        }

        // Written without any doubt but forgotten by the model: ticked.
        foreach (AmenityEvidence::CERTAIN as $amenity) {
            if (!\in_array($amenity, $amenities, true) && AmenityEvidence::isCertain($amenity, $text)) {
                $amenities[] = $amenity;
            }
        }

        if (\in_array(Amenity::CoveredTerrace, $amenities, true) && !\in_array(Amenity::Terrace, $amenities, true)) {
            $amenities[] = Amenity::Terrace;
        }

        return new ExtractedListing(
            $listing->type, self::writtenCapacity($listing->capacity, $text), $listing->bedrooms ?? self::writtenBedrooms($text), self::writtenSurface($listing->surface, $text), $listing->district,
            $amenities, $listing->petsPolicy, $listing->otherFeatures, $listing->rejected,
        );
    }

    private const array OUTSIDE = [
        'parcelle', 'parcelles', 'terrain', 'terrasse', 'terrasses', 'emplacement', 'jardin', 'deck', 'parking',
        'terrace', 'plot', 'garden', 'grundstuck', 'garten', 'terras', 'perceel', 'tuin',
    ];

    /**
     * The living area only: the number must be written with "m²" and not right after
     * "parcelle", "terrasse", "terrain"… ("parcelle privative de 100 m2" is not a surface).
     * Forgotten by the model, it is read when a single one is written.
     */
    private static function writtenSurface(?int $surface, string $text): ?int
    {
        $words = self::amountWords($text);
        preg_match_all('/(?<= )(\d{2,3}) ?(?:m ?2|metres? carres?|qm|quadratmeter|sq ?m|square met(?:re|er)s?|vierkante meter)(?= )/', $words, $found, \PREG_OFFSET_CAPTURE);

        $written = [];
        foreach ($found[1] as [$number, $offset]) {
            $before = \array_slice(explode(' ', trim(substr($words, 0, $offset))), -5);
            if ([] === array_intersect($before, self::OUTSIDE)) {
                $written[] = (int) $number;
            }
        }

        if (null === $surface) {
            return 1 === \count($found[1]) && 1 === \count($written) && $written[0] >= 12 && $written[0] <= 150 ? $written[0] : null;
        }

        return \in_array($surface, $written, true) ? $surface : null;
    }

    /**
     * "6 personnes", "5 couchages": one number written, it is the capacity; none, it stays
     * empty; several, the model's pick if it is one of them. A range ("4-6 personnes") is none.
     */
    private static function writtenCapacity(?int $capacity, string $text): ?int
    {
        $words = self::amountWords($text);
        // On the folded text, not the amount words: "32 – 3 couchages" is 3, "4-6 personnes" a range.
        preg_match_all('/(?<![\d.,])(?<!\d-)(?<!\d -)(?<!\d a )(?<!\d to )(?<!\d bis )(?<!\d tot )(\d{1,2}) ?(?:personnes?|personen|persons?|pers\b|people|guests?|gasten?\b|couchages?|schlafplatze|slaapplaatsen|places\b|voyageurs)/', MonthLabel::fold($text), $found);
        // "Nombre de couchages : 6", "Capacité : 7" (the order of the form fields of listing sites).
        preg_match_all('/ (?:couchages?|sleeps|capacite(?: d accueil)?) (\d{1,2})(?= )(?! (?:chambres?|lits?|m ?2|adultes?|enfants?|pers\w*|bebes?))/', $words, $reversed);
        // The label first only when no number comes before a noun: "6 couchages (3 adultes)" is 6.
        $written = array_values(array_unique(array_map(intval(...), [] !== $found[1] ? $found[1] : $reversed[1])));

        return match (true) {
            1 === \count($written) => $written[0],
            \in_array($capacity, $written, true) => $capacity,
            // "6 couchages … une chambre (4 couchages)": the whole first, then its parts.
            null === $capacity && \count($written) > 1 && $written[0] === max($written) => $written[0],
            default => null,
        };
    }

    /**
     * Only when the model found none: "3 chambres" written before any other room, or the last one
     * numbered ("chambre principale … deuxième chambre" is 2). Never an addition: "une chambre
     * parentale et 2 chambres enfants" is left for the owner to fill.
     */
    private static function writtenBedrooms(string $text): ?int
    {
        $words = self::amountWords($text);
        preg_match_all('/ (?:(\d) )?(?:chambres?|bedrooms?|schlafzimmer|slaapkamers?)(?= )(?! (?:d |pour )?(?:les )?(?:enfants?|invites?|amis|children|kinder\w*|for kids) )/', $words, $found);
        // "3 chambres : 1 chambre …, 1 chambre …, 1 chambre …" adds up, "2 chambres et 1 chambre" does not.
        $details = array_sum(array_map(intval(...), \array_slice($found[1], 1)));
        if ((int) ($found[1][0] ?? 0) > 1 && \in_array($details, [0, (int) $found[1][0]], true)) {
            return (int) $found[1][0];
        }

        foreach ([3 => 'troisieme|3e|3eme|third|dritte\w*|derde', 2 => 'deuxieme|seconde|2e|2eme|second|zweite\w*|tweede'] as $number => $ordinal) {
            if (1 === preg_match('/ (?:'.$ordinal.') (?:chambre|bedroom|schlafzimmer|slaapkamer) /', $words)) {
                return $number;
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Service\ListingImport;

use App\Enum\Amenity;

/**
 * The safety net of the import: what the owner wrote and the reading did not take. The model may
 * miss a line and the review may refuse one; neither may happen in silence. The text is compared
 * with the result, without any AI, and every price, date or equipment left aside is shown to the
 * owner, who knows whether it matters.
 *
 * It only asks, it never adds: a line too many here costs a glance, a missed one costs a
 * double booking.
 */
final class LeftOut
{
    /** Below, in euros: entrance fees and small extras, never a rent. */
    private const int LOWEST_PRICE = 30;

    /** Longest quote of the listing, in characters. */
    private const int EXCERPT = 110;

    private const string EURO = '(?:€|euros?\b|eur\b)';
    private const string WEEK_OR_NIGHT = '(?:semaines?|sem|nuits?|nuitees?|weeks?|nights?|wochen?|nachte?|weken)\b';

    /** What the other amounts of a listing pay for: none of it is the rent. */
    private const string FEE = '(?:cautions?|depot|garantie|menage|nettoyage|acomptes?|arrhes|reservation|taxes?|frais|redevances?|droits?|entrees?|badges?|supplements?|option\w*'
        .'|anima\w*|chiens?|chats?|velos?|linge|draps?|serviettes?|electricite|kwh?|personnes?|pers|adultes?|enfants?|remises?|reductions?|rabais'
        .'|deposit|cleaning|fees?|tax|dogs?|pets?|towels?|sheets|linen|bikes?|extra|person|people|adults?|child(?:ren)?|discount'
        .'|kaution|\w*reinigung|anzahlung|kurtaxe|hunde?|haustiere?|bettwasche|fahrrader|personen|erwachsene|kinder|rabatt'
        .'|borg|schoonmaak\w*|aanbetaling|toeristenbelasting|hond|huisdier\w*|beddengoed|persoon|korting)';
    /** "ménage compris", "draps inclus": then the amount next to it is the rent after all. */
    private const string INCLUDED = '(?:\W+\w+){0,2}\W+(?:compris\w*|inclus\w*|included|inklusive|inbegriffen|inbegrepen|inclusief)\b';

    /** Lines about the fees of the domain: their dates are not those of the home. */
    private const string DOMAIN_FEES = '/\b(?:taxe|frais|redevances?|droits?|sejours? chez|(?:par|\/) ?pers\w*|kurtaxe|pro person|per person|toeristenbelasting)\b/';

    /** Already let (regular expressions). "loue" alone is the verb ("loue bungalow"), told apart on the accent. */
    private const array TAKEN = [
        'lou(?:é|ée|és|ées)(?!\s+(?:à|a|au|par|pour|uniquement|seulement|meublé)\b)', 'd[ée]j[àa] lou\w*', 'occup[ée]\w*', 'complet', 'compl[èe]te?s?',
        'indispo\w*', '(?:non|pas|plus)(?: de)? dispo\w*', 'r[ée]serv[ée]e?s?', 'prise?(?! en| soin)',
        'booked', 'taken', 'rented', 'unavailable', 'not available',
        'vermietet', 'belegt', 'ausgebucht', 'nicht (?:verf[üu]gbar|frei)',
        'verhuurd', 'bezet', 'gereserveerd', 'niet beschikbaar',
    ];
    private const string FREE = '/\b(?:libres?|(?<!non )(?<!pas )(?<!plus )(?<!pas de )dispo\w*|sauf|hors|hormis|except|free|(?<!not )available|frei|(?<!nicht )verfugbar|ausser|vrij|(?<!niet )beschikbaar|behalve)\b/';

    private const string SEASON = '/\b(?:\w*saison|\w*season|\w*seizoen|printemps|ete|automne|hiver|vacances|paques|toussaint|noel|spring|summer|autumn|winter|easter|holidays|fruhling|sommer|herbst|ostern|\w*ferien|lente|zomer|herfst|pasen|vakantie)\b/';

    private const string PETS = '/ (?:animal|animaux|chiens?|chats?|toutous?|dogs?|cats?|pets?|hunde?|katzen?|haustiere?|honden?|huisdier(?:en)?) /';

    /**
     * One per line of the listing, quoted: the owner sees at once what is missing.
     *
     * @return list<string> questions in French (I18n\Translator does the rest), none when all was taken
     */
    public static function questions(string $text, ListingExtraction $extraction, \DateTimeImmutable $today): array
    {
        // Already over, a taken range never reaches the calendar (ImportProposal): it explains
        // nothing, unless the listing itself is about a past year.
        $upcoming = array_values(array_filter($extraction->unavailable, static fn (ExtractedUnavailability $range): bool => $range->end > $today));
        $lines = [];
        $written = [];
        foreach (self::sentences($text) as $sentence) {
            $read = self::withoutPastAsides($sentence, $today);
            $line = ['text' => $sentence, 'read' => $read, 'words' => MonthLabel::fold($read), 'rents' => self::rentsIn($read), 'days' => [], 'months' => []];
            if (1 !== preg_match(self::DOMAIN_FEES, $line['words'])) {
                $line['days'] = self::daysIn($line['words']);
                $line['months'] = [] === $line['days'] ? self::monthsIn($line['words']) : [];
            }
            if ([] !== $line['days'] || [] !== $line['months'] || 1 === preg_match(self::SEASON, $line['words'])) {
                foreach (array_unique($line['rents']) as $rent) {
                    $written[$rent] = ($written[$rent] ?? 0) + 1;
                }
            }
            $lines[] = $line;
        }

        $questions = [];
        foreach ($lines as $line) {
            $unavailable = self::isAboutThePast($line['words'], $today) ? $extraction->unavailable : $upcoming;
            $missing = self::missingRent($line['rents'], $extraction->periods)
                ?? self::missingDay($line['days'], $line['months'], $line['rents'], $line['read'], $line['words'], $extraction->periods, $unavailable)
                ?? self::lostRepeat($line['rents'], $written, $extraction->periods);
            if (null !== $missing) {
                $questions[] = \sprintf('« %s » : pas repris en entier. Ajoutez ce qui manque si besoin.', self::excerpt($line['text'], $missing));
            }
        }

        return array_values(array_unique($questions));
    }

    /**
     * Written, yet not ticked: the model did not take it, or its words may mean something else.
     *
     * @param list<Amenity> $ticked
     *
     * @return list<Amenity>
     */
    public static function amenities(string $text, array $ticked): array
    {
        return array_values(array_filter(
            Amenity::cases(),
            static fn (Amenity $amenity): bool => !\in_array($amenity, $ticked, true) && AmenityEvidence::isWritten($amenity, $text),
        ));
    }

    public static function mentionsPets(string $text): bool
    {
        return 1 === preg_match(self::PETS, AmenityEvidence::words($text));
    }

    /**
     * The amounts of a sentence that may be a rent, by position in the sentence.
     *
     * @return array<int, int>
     */
    private static function rentsIn(string $sentence): array
    {
        // "2 950 €", "1.000 €"; not "17/07 750 €".
        $words = (string) preg_replace('/(?<![\d.,\/-])([1-9])[ .\x{a0}\x{202f}](\d{3})(?=\s*'.self::EURO.')/u', '$1$2', MonthLabel::fold($sentence));
        $number = '(?<![\d.,\/])(\d{2,5})(?:[.,]00)?';
        $amount = '~'.$number.'\s*'.self::EURO
            .'|'.$number.'\s*(?:/|par|a la|la|per|pro|je|a)\s*'.self::WEEK_OR_NIGHT
            .'|'.$number.'(?=\s*(?:€|euros?)?\s*(?:-|–|—|a|et|ou|to|and|or|bis|und|tot|en)\s*\d{2,5}\s*'.self::EURO.')'
            .'|(?:€|\beur)\s*(\d{2,5})(?!\d)~u';

        $rents = [];
        $offset = 0;
        foreach (preg_split('/,(?!\d)/', $words) ?: [] as $clause) {
            preg_match_all($amount, $clause, $found, \PREG_OFFSET_CAPTURE | \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
            $previous = 0;
            foreach ($found as $match) {
                $value = (int) ($match[1][0] ?? $match[2][0] ?? $match[3][0] ?? $match[4][0] ?? 0);
                $start = (int) $match[0][1];
                $end = $start + \strlen((string) $match[0][0]);
                if ($value >= self::LOWEST_PRICE && !self::isFee(substr($clause, $previous, $start - $previous), substr($clause, $end))) {
                    $rents[$offset + $start] = $value;
                }
                $previous = $end;
            }
            $offset += \strlen($clause) + 1;
        }

        return $rents;
    }

    /**
     * @param array<int, int>       $rents
     * @param list<ExtractedPeriod> $periods
     *
     * @return int|null where it is written
     */
    private static function missingRent(array $rents, array $periods): ?int
    {
        foreach ($rents as $position => $rent) {
            if ([] === self::periodsAt([$rent], $periods)) {
                return $position;
            }
        }

        return null;
    }

    /**
     * The same price written for two seasons, and only one taken: "printemps 450 € … septembre 450 €".
     *
     * @param array<int, int>       $rents
     * @param array<int, int>       $written number of dated lines, by amount
     * @param list<ExtractedPeriod> $periods
     */
    private static function lostRepeat(array $rents, array $written, array $periods): ?int
    {
        foreach ($rents as $position => $rent) {
            if (($written[$rent] ?? 0) > 1 && $written[$rent] > \count(self::periodsAt([$rent], $periods))) {
                return $position;
            }
        }

        return null;
    }

    /**
     * @param array<int, int>       $rents
     * @param list<ExtractedPeriod> $periods
     *
     * @return list<ExtractedPeriod> those with one of these prices
     */
    private static function periodsAt(array $rents, array $periods): array
    {
        return array_values(array_filter($periods, static fn (ExtractedPeriod $period): bool => [] !== array_filter(
            $period->prices,
            static fn (ExtractedPrice $price): bool => \in_array($price->amount, $rents, true),
        )));
    }

    private static function isFee(string $before, string $after): bool
    {
        return 1 === preg_match('/\b'.self::FEE.'\b(?!'.self::INCLUDED.')/u', $before)
            || 1 === preg_match('/^(?:uros)?[^a-z\d]*(?:(?:de|d|pour|par|en|a|le|la|les|l|un|une|for|per|fur|pro|voor|sortie)[^a-z\d]+)*'.self::FEE.'\b(?!'.self::INCLUDED.')/u', $after);
    }

    /**
     * A day, or a month when no day is written ("août complet", "juin : 600 €"), that neither a
     * rate nor the calendar explains.
     *
     * @param array<int, array{int, int}>   $days        by position: day, month
     * @param array<int, int>               $months      by position
     * @param array<int, int>               $rents
     * @param list<ExtractedPeriod>         $all
     * @param list<ExtractedUnavailability> $unavailable
     */
    private static function missingDay(array $days, array $months, array $rents, string $sentence, string $words, array $all, array $unavailable): ?int
    {
        $taken = 1 === preg_match('/\b(?:'.implode('|', self::TAKEN).')(?!\p{L})/iu', $sentence);
        $mixed = 1 === preg_match(self::FREE, $words);
        // "Du 11 au 18 juillet : 900 €, déjà loué" must close the calendar, its rate is not enough.
        $closed = $taken && !$mixed;

        // With the prices written without "€" when they were taken: "juin 500 juil 850 aout 900 la sem".
        preg_match_all('/(?<![\d.,£$])\d{2,5}(?![\d.,]\d|\d)/u', $words, $numbers);
        $priced = [] === $rents ? [] : self::periodsAt([...$rents, ...array_map(intval(...), $numbers[0])], $all);
        $periods = match (true) {
            $closed => [],
            [] !== $priced => $priced,
            default => $all,
        };

        foreach ($days as $position => [$day, $month]) {
            if (!self::isCovered($day, $month, $periods, $unavailable, $taken)) {
                return $position;
            }
        }
        if ($closed || [] !== $priced) {
            foreach ($months as $position => $month) {
                if (!self::isMonthCovered($month, $periods, $unavailable)) {
                    return $position;
                }
            }
        }

        return null;
    }

    /**
     * Every day written with its month: "17/07", "19.06.-17.07.", "du 3 au 10 et du 17 au 24
     * juillet", "3. bis 17. Juli", "June 12".
     *
     * @return array<int, array{int, int}> by position: day, month
     */
    private static function daysIn(string $words): array
    {
        $days = [];
        $names = self::months();
        $anyMonth = '(?:'.implode('|', array_keys($names)).')';

        // "4/6 personnes", "10.5 m": digits alone are a date only when written like one.
        preg_match_all(
            '~(?<![\d/.,])(?<word>\b(?:du|au|le|les|des|et|from|to|until|till|vom|bis|ab|und|van|tot|the|and)\s*|[-–—]\s*)?(?<d>\d{1,2})\s?[/.]\s?(?<m>\d{1,2})(?<y>[/.]\s?(?:20)?\d\d)?(?![\d/])(?!\s*(?:pers|couv|place|couchage|m\b|m2|m²|km|cm|€|euro|h\b|ans\b|kw|l\b|feux|'.$anyMonth.'\b))~u',
            $words,
            $numeric,
            \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL,
        );
        foreach ($numeric as $match) {
            $day = (int) $match['d'][0];
            $month = (int) $match['m'][0];
            $plain = null === $match['word'][0] && null === ($match['y'][0] ?? null) && 4 !== \strlen($match['d'][0].$match['m'][0]);
            if (!$plain && $day >= 1 && $day <= 31 && $month >= 1 && $month <= 12) {
                $days[(int) $match['d'][1]] = [$day, $month];
                // Blanked, same length: its month is not the day of the next one.
                $words = substr_replace($words, str_repeat('#', \strlen((string) $match[0][0])), (int) $match[0][1], \strlen((string) $match[0][0]));
            }
        }

        $ordinal = '(?:er|e|st|nd|rd|th)?';
        preg_match_all(
            '~(?<![\d/.,])(\d{1,2})(?=(?!\d)'.$ordinal.'(?![a-z])'.ExtractionReview::sameMonth($ordinal).'\b('.$anyMonth.')\b)~u',
            str_replace('€', 'eur', $words), // same length: an amount is not a day
            $before,
            \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE,
        );
        // Only in an English sentence: "septembre 26" is the year.
        if (1 === preg_match('/\b(?:from|to|until|till|the|and)\b/', $words)) {
            preg_match_all('~\b(?<m>'.$anyMonth.')\s+(?:the\s+)?(?<d>\d{1,2})'.$ordinal.'(?=\s*(?:[,.;)–—-]|$|(?:to|and|until|till)\b))~u', $words, $after, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
            foreach ($after as $match) {
                $before[] = [$match[0], $match['d'], $match['m']];
            }
        }
        foreach ($before as $match) {
            if ((int) $match[1][0] >= 1 && (int) $match[1][0] <= 31) {
                $days[(int) $match[1][1]] = [(int) $match[1][0], $names[$match[2][0]]];
            }
        }
        ksort($days);

        return $days;
    }

    /**
     * @return array<int, int> by position
     */
    private static function monthsIn(string $words): array
    {
        $names = self::months();
        preg_match_all('/\b(?:'.implode('|', array_keys($names)).')\b/', $words, $found, \PREG_OFFSET_CAPTURE);

        return array_combine(array_column($found[0], 1), array_map(static fn (string $name): int => $names[$name], array_column($found[0], 0)));
    }

    /**
     * @return array<string, int>
     */
    private static function months(): array
    {
        $names = [];
        for ($month = 1; $month <= 12; ++$month) {
            $names += array_fill_keys(MonthLabel::namesOf($month), $month);
        }

        return $names;
    }

    /**
     * @param list<ExtractedPeriod>         $periods
     * @param list<ExtractedUnavailability> $unavailable
     * @param bool                          $taken       already let, written next to a rate: only the bounds of the rate explain a date
     */
    private static function isCovered(int $day, int $month, array $periods, array $unavailable, bool $taken): bool
    {
        foreach ($unavailable as $range) {
            if (self::contains($range->start, $range->end, $day, $month)) {
                return true;
            }
        }

        foreach ($periods as $period) {
            if (null === $period->start || null === $period->end) {
                // Its dates are already asked for (ExtractionRules).
                if (1 === preg_match('/(?<!\d)0?'.$day.'(?!\d)/', $period->label)) {
                    return true;
                }
                continue;
            }
            $bounds = array_map(static fn (\DateTimeImmutable $bound): string => $bound->format('j/n'), [$period->start, $period->end, $period->end->modify('-1 day')]);
            if (\in_array($day.'/'.$month, $bounds, true) || (!$taken && self::contains($period->start, $period->end, $day, $month))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<ExtractedPeriod>         $periods
     * @param list<ExtractedUnavailability> $unavailable
     */
    private static function isMonthCovered(int $month, array $periods, array $unavailable): bool
    {
        foreach ([...$periods, ...$unavailable] as $range) {
            if (null === $range->start || null === $range->end) {
                return true; // asked for already (ExtractionRules)
            }
            for ($day = $range->start; $day < $range->end; $day = $day->modify('+7 days')) {
                if ((int) $day->format('n') === $month) {
                    return true;
                }
            }
            if ((int) $range->end->modify('-1 day')->format('n') === $month) {
                return true;
            }
        }

        return false;
    }

    /**
     * "Tarifs 2027 (en 2026 c'était 950 € en août)": last year's price, for information. Blanked at
     * the same length, positions do not move.
     */
    private static function withoutPastAsides(string $sentence, \DateTimeImmutable $today): string
    {
        return (string) preg_replace_callback(
            '/\([^()]*\)/u',
            static fn (array $aside): string => self::isAboutThePast($aside[0], $today) ? str_repeat(' ', mb_strlen($aside[0])) : $aside[0],
            $sentence,
        );
    }

    /** "Loué du 3 au 10 juillet 2026", read in 2027. */
    private static function isAboutThePast(string $words, \DateTimeImmutable $today): bool
    {
        preg_match_all('/(?<!\d)20[2-9]\d(?!\d)/', $words, $years);

        return [] !== $years[0] && (int) max($years[0]) < (int) $today->format('Y');
    }

    private static function contains(\DateTimeImmutable $start, \DateTimeImmutable $end, int $day, int $month): bool
    {
        for ($year = (int) $start->format('Y'); $year <= (int) $end->format('Y'); ++$year) {
            $date = $start->setDate($year, $month, $day);
            if ($date >= $start && $date <= $end) {
                return true;
            }
        }

        return false;
    }

    /** The line itself, or what surrounds the missing part when it is long. */
    private static function excerpt(string $sentence, int $position): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', $sentence), " \t-–—*•:»«");
        if (mb_strlen($line) <= self::EXCERPT) {
            return $line;
        }

        $start = max(0, min($position - 40, mb_strlen($line) - self::EXCERPT));
        $cut = mb_substr($line, $start, self::EXCERPT);
        $cut = 0 === $start ? $cut : '…'.preg_replace('/^\S*\s/u', '', $cut);

        return $start + self::EXCERPT >= mb_strlen($line) ? $cut : preg_replace('/\s\S*$/u', '', $cut).'…';
    }

    /**
     * @return list<string>
     */
    private static function sentences(string $text): array
    {
        // Not after a digit: "3. bis 17. Juli".
        return array_values(array_filter(
            preg_split('/[\n;!?]|(?<!\d)\.(?=\s)/', $text) ?: [],
            static fn (string $sentence): bool => '' !== trim($sentence),
        ));
    }
}

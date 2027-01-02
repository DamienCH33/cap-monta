<?php

declare(strict_types=1);

namespace App\Service\ListingImport;

use App\Enum\Amenity;

/**
 * Is an equipment really written in the listing? The model ticks boxes from impressions
 * ("tout confort" → wifi, television, parking: 20 ticks out of nowhere in the first evaluation,
 * 23/09). The PHP looks for the words themselves and unticks what it cannot find.
 * It ticks on its own only the few equipments whose words
 * leave no doubt (CERTAIN): the model finds, the PHP checks. An untick is cheap, the owner ticks
 * it back; a box ticked for nothing ends up promised to a tenant.
 */
final class AmenityEvidence
{
    /** Regular expressions on the folded text (lower case, no accents, words separated by one space). */
    private const array TERMS = [
        'climatisation' => ['clim', 'climatis\w*', 'air conditionne\w*'],
        'chauffage' => ['chauffage', 'chauffes?(?! eau)', 'chauffants?', 'radiateurs?', 'poele'],
        'television' => ['tv', 'tele', 'televiseurs?', 'televisions?', 'ecran plat'],
        'wifi' => ['wi ?fi', 'internet', 'box'],
        'lave-vaisselle' => ['lave ?vaisselle', 'machine a laver la vaisselle'],
        'micro-ondes' => ['micro ?ondes?'],
        'four' => ['fours?'],
        'cafetiere' => ['cafetieres?', 'cafe', 'nespresso', 'senseo', 'dolce ?gusto', 'tassimo', 'expresso', 'percolateur'],
        'terrasse' => ['terrasses?', 'deck'],
        'terrasse-couverte' => ['terrasses?(?: \w+){0,4} (?:couverte|fermee|abritee)s?', 'terrasses?(?: \w+){0,6} (?:une )?partie couverte', 'auvent', 'pergola'],
        'salon-de-jardin' => ['salons? de jardin', 'mobilier (?:de jardin|d exterieur|exterieur|de salon)', 'salons? (?:d )?exterieurs?', 'salle a manger d exterieure?', 'tables? de jardin'],
        'plancha' => ['planchas?'],
        'barbecue' => ['barbe?c\w*', 'bbq'],
        'douche-exterieure' => ['douches?(?: \w+){0,3} exterieure?s?', 'douches? (?:solaires?|de jardin)'],
        'lave-linge' => ['lave ?linge', 'machine a laver(?! la vaisselle)', 'machine a laver la vaisselle et (?:le )?linge'],
        'parking' => ['parking', 'stationnement', 'places? (?:de |pour (?:la |une |\d )?)?(?:voitures?|parking)', 'garer'],
        'linge-fourni' => ['(?:linge|draps|serviettes)(?: \w+){0,3} (?:fournis?|inclus)'],
        'lit-bebe' => ['lits? (?:de )?bebes?', 'lits? parapluies?', 'berceau'],
        'velos' => ['velos?'],
    ];

    /** The same equipment in a listing pasted in English, German or Dutch. */
    private const array FOREIGN_TERMS = [
        'climatisation' => ['klimaanlagen?', 'klimatisiert\w*', 'air ?con(?:dition\w*)?', 'airco'],
        'chauffage' => ['heizung(?:en)?', 'heating', 'heaters?', 'verwarming'],
        'television' => ['fernseher', 'televisie'],
        'wifi' => ['wlan'],
        'lave-vaisselle' => ['spulmaschinen?', 'geschirrspul(?:er|maschine)', 'dishwasher', 'vaatwasser', '(?:vaatwas|afwas)machine'],
        'micro-ondes' => ['mikrowellen?', 'microwaves?', 'magnetron'],
        'four' => ['backofen', '(?<!microwave )oven'],
        'cafetiere' => ['kaffeemaschinen?', 'coffee (?:maker|machine)', 'koffie(?:zetapparaat|zetter|machine)'],
        'terrasse' => ['terraces?', 'terras'],
        'terrasse-couverte' => ['uberdachte\w*(?: \w+)? terrassen?', 'terrassen? uberdacht', 'covered(?: \w+)? (?:terrace|deck)', 'overdekte?(?: \w+)? terras'],
        'salon-de-jardin' => ['gartenmobel', '(?:garden|outdoor|patio) furniture', 'tuin(?:meubel\w*|set)'],
        // Not "micro-ondes grill" nor "four avec grill": those cook indoors.
        'barbecue' => ['(?:gas|holzkohle|elektro)grill', '(?<!ondes )(?<!onde )(?<!four )(?<!avec )(?<!fonction )(?<!oven )grill'],
        'douche-exterieure' => ['aussendusche', '(?:outdoor|outside) shower', 'buitendouche'],
        'lave-linge' => ['waschmaschinen?', 'washing machine', 'wasmachine'],
        'parking' => ['parkplatz', 'stellplatz', 'carport', 'parkeerplaats'],
        'linge-fourni' => ['bettwasche(?: \w+){0,3} (?:inklusive|inbegriffen|vorhanden)', '(?:linen|sheets|towels)(?: \w+){0,3} (?:included|provided)', '(?:beddengoed|lakens)(?: \w+){0,3} (?:inbegrepen|inclusief)'],
        'lit-bebe' => ['(?:baby|kinder|reise)bett', '(?:travel|baby) cot', '(?:baby|kinder)bed(?:je)?'],
        'velos' => ['fahrrad(?:er)?', '(?:bikes?|bicycles?)(?! (?:storage|shed|rental|hire))', 'fietsen'],
    ];

    /**
     * Equipment whose words leave no doubt: when the listing writes them and the model forgot
     * them, the PHP ticks them itself. Not the others: "café" may be the one down the road,
     * "internet" the booking channel, "vélos" a rental shop.
     */
    public const array CERTAIN = [
        Amenity::AirConditioning, Amenity::Dishwasher, Amenity::Microwave, Amenity::WashingMachine,
        Amenity::OutdoorShower, Amenity::Plancha, Amenity::Barbecue, Amenity::CoveredTerrace,
        Amenity::Parking, Amenity::Television, Amenity::Oven, Amenity::CoffeeMaker,
    ];

    /** For those, only these words leave no doubt: a car park at the gate is not a space of one's own. */
    private const array CERTAIN_TERMS = [
        'parking' => ['places? (?:de parking|(?:de |pour )?(?:la |une |\d )?voitures?)'],
        'television' => ['tv', 'televiseurs?', 'televisions?', 'fernseher', 'televisie'],
        'cafetiere' => ['cafetieres?', 'nespresso', 'senseo', 'dolce ?gusto', 'tassimo', 'kaffeemaschinen?', 'coffee (?:maker|machine)', 'koffie(?:zetapparaat|zetter|machine)'],
    ];

    /** A word just before the match that cancels it ("pas de télé", "sans wifi"). */
    private const array NEGATIONS = [
        'pas', 'sans', 'aucun', 'aucune', 'ni', 'non',
        'not', 'without', 'kein', 'keine', 'keinen', 'ohne', 'nicht', 'geen', 'zonder', 'niet',
    ];

    /** Right after the match: paid on top, so not part of the home ("3 vélos à la location", "clim en option"). */
    private const string PAID = '/^ (?:(?:en|as an?|als|tegen) (?:option\w*|supplement|extra)|payante?s?)(?= )/';
    private const string FOR_HIRE = '/^ (?:(?:a la|en|en mode) location|a louer|zu mieten|te huur|for (?:hire|rent))(?= )/';

    /** A place for bikes is not bikes ("local à vélos", "garage à vélos"). */
    private const array NOT_BIKES = ['local', 'garage', 'abri', 'range', 'remise', 'parking'];

    public static function isWritten(Amenity $amenity, string $text): bool
    {
        return self::isNamed($amenity, [...self::TERMS[$amenity->value], ...self::FOREIGN_TERMS[$amenity->value] ?? []], $text);
    }

    /** For an equipment of CERTAIN: written without any doubt, ticked even when the model forgot it. */
    public static function isCertain(Amenity $amenity, string $text): bool
    {
        return isset(self::CERTAIN_TERMS[$amenity->value])
            ? self::isNamed($amenity, self::CERTAIN_TERMS[$amenity->value], $text)
            : self::isWritten($amenity, $text);
    }

    /**
     * @param list<string> $terms
     */
    private static function isNamed(Amenity $amenity, array $terms, string $text): bool
    {
        $text = self::words($text);

        foreach ($terms as $term) {
            if (preg_match_all('/(?<= )'.$term.'(?= )/', $text, $matches, \PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }
            foreach ($matches[0] as [$found, $offset]) {
                // The three words before, in the same sentence ("… pas acceptés. Grande terrasse").
                $sentence = strrchr(' '.substr($text, 0, $offset), '|');
                $before = \array_slice(explode(' ', trim(false === $sentence ? substr($text, 0, $offset) : substr($sentence, 1))), -3);
                $cancelled = [] !== array_intersect($before, self::NEGATIONS)
                    || 'no' === end($before) // right before only: "bungalow no 12, clim" denies nothing
                    || 1 === preg_match('/ (?:non|pas|not|nicht|niet) /', ' '.$found.' ')
                    || 1 === preg_match(self::PAID, substr($text, $offset + \strlen($found)))
                    || (Amenity::Bikes === $amenity && (
                        [] !== array_intersect($before, self::NOT_BIKES)
                        || \in_array(end($before), ['par', 'per', 'pro'], true) // "20 € par vélo"
                        || 1 === preg_match(self::FOR_HIRE, substr($text, $offset + \strlen($found)))
                    ));

                if (!$cancelled) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Lower case, no accents, words separated by one space, "|" between sentences.
     */
    public static function words(string $text): string
    {
        // "Four micro-ondes" is no oven, "four, micro-ondes" is both: told apart before the commas
        // go. In English, "four people" and "sleeps four" are no oven either.
        $text = (string) preg_replace(
            ['/\bfours? (?:a )?(?=micro)/', '/\b(?:for|sleeps|of|or|to|up to) four\b/', '/\bfour(?= (?:[a-z]+ )?(?:people|persons|guests|adults|children|kids|beds|bedrooms|rooms|nights|weeks|days|burners|rings|hobs|chairs|seats|bikes|bicycles|sunbeds|minutes)\b)/'],
            '',
            MonthLabel::fold($text),
        );
        $text = (string) preg_replace('/[.!?;\n]+/', ' | ', $text);
        $text = (string) preg_replace('/(\d)(?=[a-z])/', '$1 ', $text); // "2Vélos"

        return ' '.trim((string) preg_replace('/[^a-z0-9|]+/', ' ', $text)).' ';
    }
}

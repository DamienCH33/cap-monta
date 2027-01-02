<?php

declare(strict_types=1);

namespace App\Service\ListingImport;

/**
 * Takes the phone and email out of the owner's text, with the words that only introduced them:
 * "merci de m'appeler au 06… après 18h" must not leave "merci de m'appeler au après 18h" on a
 * public page. Only the sentences that carry a contact are touched, the rest stays word for word.
 */
final class ContactRemoval
{
    /** Stands for a contact while its sentence is being cut. */
    private const string MARK = "\u{E000}";

    /** Words that invite to get in touch, in the four languages of the site (regular expressions). */
    private const array INVITES = [
        'contact\w*', 'joindre', 'joignable\w*', 't[ée]l(?:[ée]ph\w*)?', 'portable', 'courriel', '(?:m[’\']?)?appel\w*', 'rappel\w*',
        '[ée]cri(?:re|vez)\w*', 'e-?mails?', 'mails?', 'sms', 'whats ?app', 'phone', 'call', '(?:text|message|reach) me',
        'kontakt\w*', 'telef\w*', 'handy', 'anruf\w*', 'rufen', 'bellen',
    ];

    /** Words left hanging once what they announced is gone. */
    private const array LINKS = [
        'merci', 'svp', 'de', 'd', 'me', 'm', 'nous', 'n', 'veuillez', 'vous', 'pouvez', 'ou', 'et', 'au', 'par', '[àa]', 'pour', 'plus', 'l', 'le', 'la', 'sur', 'via',
        'please', 'for', 'or', 'of', 'and', 'bitte', 'oder', 'und', 'bei', 'unter', 'graag',
    ];

    /** When to call, or "laisser un message", said after the number: gone with it. */
    private const string WHEN = '/^(?:(?:merci de |please )?(?:laisse[rz]|leave)\b.*(?:messages?|sms|msg)\b.*|(?:de|en|le|la|apr[èe]s|avant|entre|[àa] partir de|plut[ôo]t|uniquement|after|before|nach|ab|abends|evenings?|na|voor)\b.*(?:soir\w*|matin\w*|midi|journ[ée]e|week-?end|pr[ée]f[ée]rence|\d{1,2}\s?h|\d{1,2}\s?(?:am|pm|uhr|uur)).*|abends|evenings?)$/iu';

    /**
     * @param list<string> $contacts as found in this text by ContactDetector
     */
    public static function from(string $text, array $contacts): string
    {
        if ([] === $contacts) {
            return $text;
        }

        $marked = str_replace($contacts, self::MARK, $text);
        // "Tél. 06…": that full stop does not end a sentence.
        $marked = (string) preg_replace('/\b('.self::words(self::INVITES).')\s*\.\s*(?='.self::MARK.')/iu', '$1 ', $marked);

        $lines = [];
        foreach (explode("\n", $marked) as $line) {
            if (!str_contains($line, self::MARK)) {
                $lines[] = $line;
                continue;
            }
            $sentences = array_map(self::sentence(...), preg_split('/(?<=[.!?])\s+/u', trim($line)) ?: []);
            $line = implode(' ', array_filter($sentences, static fn (string $sentence): bool => '' !== $sentence));
            if ('' !== $line) {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    private static function sentence(string $sentence): string
    {
        if (!str_contains($sentence, self::MARK)) {
            return $sentence;
        }

        $end = 1 === preg_match('/[.!?]+$/u', $sentence, $match) ? $match[0] : '';
        $kept = '';
        // Clause by clause: "Bungalow calme, 2 chambres, contact 06…" keeps its first two.
        $parts = preg_split('/(\s*[,;(]\s*|\s+[-–—|•]\s+)/u', substr($sentence, 0, \strlen($sentence) - \strlen($end)), -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [];
        for ($i = 0; $i < \count($parts); $i += 2) {
            $clause = match (true) {
                str_contains($parts[$i], self::MARK) => self::clause($parts[$i]),
                $i > 1 && str_contains($parts[$i - 2], self::MARK) && self::isAboutTheCall($parts[$i]) => '',
                default => $parts[$i],
            };
            if ('' !== $clause) {
                $kept .= ('' === $kept ? '' : $parts[$i - 1] ?? '').$clause;
            }
        }
        $kept = trim(substr_count($kept, ')') > substr_count($kept, '(') ? str_replace(')', '', $kept) : $kept);

        $words = self::countWords($kept);
        $onlyAnInvitation = ($words <= 2 && 1 !== preg_match('/\d/', $kept))
            || ($words <= 6 && 1 === preg_match('/^(?:pour|merci|for|für|voor)\b|\b'.self::words(self::INVITES).'\b/iu', $kept));

        return $onlyAnInvitation ? '' : $kept.$end;
    }

    private static function clause(string $clause): string
    {
        $around = explode(self::MARK, $clause);
        $before = $around[0];
        $after = trim($around[\count($around) - 1]);
        $hanging = self::isAboutTheCall($after)
            || 1 === preg_match('/^(?:pour|for|für|voor)\b/iu', $after)
            || (self::countWords($after) <= 2 && 1 !== preg_match('/\d/', $after));
        $after = $hanging ? '' : ' '.$after;

        if (1 === preg_match('/\b'.self::words(self::INVITES).'\b/iu', $before, $invite, \PREG_OFFSET_CAPTURE)) {
            $before = substr($before, 0, (int) $invite[0][1]);
        }
        $before = (string) preg_replace('/(?:[\s:,’\']|\b'.self::words(self::LINKS).'\b)+$/iu', '', $before);

        return trim($before.$after);
    }

    /** "après 18h", "le soir de préférence". */
    private static function isAboutTheCall(string $words): bool
    {
        return 1 === preg_match(self::WHEN, trim($words));
    }

    /**
     * @param list<string> $words
     */
    private static function words(array $words): string
    {
        return '(?:'.implode('|', $words).')';
    }

    private static function countWords(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\d]+/u', $text);
    }
}

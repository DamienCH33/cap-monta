<?php

declare(strict_types=1);

namespace App\Service\Mail;

use App\I18n\Locales;
use App\I18n\Translator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * Every email of the site, in two versions built from one text.
 *
 * The plain text stays the source: it is what the mailers write and what the tests read. The
 * HTML version is derived from it, blank line by blank line: a link alone on its line becomes a
 * button, "Séjour : …" lines a table, a message between « » a quote. One wording to maintain,
 * and a mail client that shows only text loses nothing.
 */
final readonly class MailComposer
{
    /** Button labels (French: the catalogues translate them), by link, first match wins. */
    private const BUTTONS = [
        '#/api/verify-email#' => 'Confirmer mon adresse',
        '#/nouveau-mot-de-passe#' => 'Choisir un nouveau mot de passe',
        '#/connexion#' => 'Me connecter',
        '#/inscription#' => 'Créer un compte',
        '#/calendrier$#' => 'Mettre à jour mon calendrier',
        '#/tarifs$#' => 'Ajouter mes tarifs',
        '#/mon-espace/demandes#' => 'Voir mes demandes',
        '#/mon-espace$#' => 'Ouvrir mon espace',
        '#/conditions-generales$#' => 'Lire les conditions générales',
        '#/demande/#' => 'Suivre ma demande',
        '#/recherche#' => 'Voir les logements',
        '#/calendrier-a-jour/[^/]+/arreter$#' => 'Arrêter ce rappel',
        '#/calendrier-a-jour/[^/]+$#' => 'Rien n’a changé',
        '#/alerte/[^/]+/activer$#' => 'Activer mon alerte',
        '#/alerte/#' => 'Arrêter mon alerte',
    ];
    private const SUPPORT_BUTTON = 'Soutenir Cap Monta';
    private const OTHER_BUTTON = 'Ouvrir le lien';

    private const URL = '#^https?://\S+$#';
    /** "Séjour : …" in French, "Stay: …" elsewhere: the label ends with a letter, the space before the colon is optional. */
    private const FACT = '#^([\p{L} ]{1,19}\p{L}) ?: (.+)$#u';
    /** A line of a list, however long. */
    private const ITEM = '- ';
    private const SIGNATURE = 'Cap Monta';
    /** The editor's public address, as in the legal notice: the emails leave from a no-reply one. */
    private const CONTACT = 'contact@damienchauveau-dev.fr';

    /** A line at least this long was wrapped by hand: the next one continues the sentence. */
    private const WRAPPED = 60;

    public function __construct(
        private Environment $twig,
        private Translator $translator,
        #[Autowire('%app.mail_from%')] private string $from,
        /** Only links to the site itself become clickable inside a sentence. */
        #[Autowire('%app.front_url%')] private string $frontUrl,
        /** Page de dons (Ko-fi) : son lien devient un bouton « Soutenir Cap Monta ». */
        #[Autowire(env: 'default::SUPPORT_URL')] private ?string $supportUrl = null,
    ) {
    }

    /**
     * The text and subject come already written in the recipient's language: $locale only
     * translates what the layout adds (buttons, header, footer).
     */
    public function compose(string $to, string $subject, string $text, string $locale = Locales::SOURCE): Email
    {
        $locale = Locales::normalize($locale);
        $site = rtrim($this->frontUrl, '/');

        return (new Email())
            ->from($this->sender())
            ->to($to)
            ->subject($subject)
            ->text($text)
            ->html($this->twig->render('emails/layout.html.twig', [
                'subject' => $subject,
                // The subject is the title of the email; the header already says who writes.
                'title' => (string) preg_replace('/ — '.self::SIGNATURE.'$/u', '', $subject),
                'home' => $site.Locales::pathPrefix($locale),
                'logo' => $site.'/email/logo.png',
                'domain' => parse_url($site, \PHP_URL_HOST),
                'contact' => self::CONTACT,
                'blocks' => $this->blocks($text, $locale),
                'locale' => $locale,
                'texts' => [
                    'owners' => $this->translator->trans('Propriétaires', [], $locale),
                    'tagline' => $this->translator->trans('Locations entre particuliers · CHM Montalivet et Euronat', [], $locale),
                    'pitch' => $this->translator->trans('Cap Monta — sans commission, sans paiement en ligne.', [], $locale),
                    'support' => $this->translator->trans('Le site vit des dons de ses utilisateurs : %link%.', [], $locale),
                    'support_link' => $this->translator->trans('le soutenir', [], $locale),
                    'notice' => $this->translator->trans("Vous recevez ce message à la suite d'une action sur le site.", [], $locale),
                ],
            ]));
    }

    /** "Cap Monta" in the inbox, not "noreply@…". A name already given in MAILER_FROM wins. */
    private function sender(): Address
    {
        $from = Address::create($this->from);

        return new Address($from->getAddress(), '' === $from->getName() ? self::SIGNATURE : $from->getName());
    }

    /**
     * @return list<MailBlock>
     */
    private function blocks(string $text, string $locale): array
    {
        $blocks = [];

        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $chunk) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $chunk)), static fn (string $line): bool => '' !== $line));

            // The layout signs every email: no need to repeat it.
            if ([self::SIGNATURE] === $lines) {
                continue;
            }

            array_push($blocks, ...$this->chunk($lines, $locale));
        }

        return $blocks;
    }

    /**
     * @param list<string> $lines
     *
     * @return list<MailBlock>
     */
    private function chunk(array $lines, string $locale): array
    {
        if ([] === $lines) {
            return [];
        }

        $facts = [];
        foreach ($lines as $line) {
            if (1 !== preg_match(self::FACT, $line, $match)) {
                $facts = [];
                break;
            }
            $facts[] = [$match[1], $match[2]];
        }
        if ([] !== $facts) {
            return [MailBlock::facts($facts)];
        }

        $blocks = [];
        $paragraph = [];
        $items = [];

        foreach ($lines as $index => $line) {
            $isItem = str_starts_with($line, self::ITEM);

            if ($isItem && [] !== $paragraph) {
                $blocks[] = MailBlock::paragraph($this->paragraph($paragraph));
                $paragraph = [];
            }

            if (!$isItem && [] !== $items) {
                $blocks[] = MailBlock::list($items);
                $items = [];
            }

            if ($isItem) {
                $items[] = $this->item(substr($line, \strlen(self::ITEM)));
                continue;
            }

            $isLink = 1 === preg_match(self::URL, $line);
            // A message quoted between « »: everything from here to the end of the chunk.
            $isQuote = str_starts_with($line, '«');

            if (!$isLink && !$isQuote) {
                $paragraph[] = $line;
                continue;
            }

            if ([] !== $paragraph) {
                $blocks[] = MailBlock::paragraph($this->paragraph($paragraph));
                $paragraph = [];
            }

            if ($isLink) {
                $label = null !== $this->supportUrl && '' !== $this->supportUrl && $line === $this->supportUrl
                    ? self::SUPPORT_BUTTON
                    : self::label($line);
                $blocks[] = MailBlock::button($line, $this->translator->trans($label, [], $locale));
                continue;
            }

            $blocks[] = MailBlock::quote(trim(implode("\n", array_slice($lines, $index)), "«» \n"));

            return $blocks;
        }

        if ([] !== $paragraph) {
            $blocks[] = MailBlock::paragraph($this->paragraph($paragraph));
        }

        if ([] !== $items) {
            $blocks[] = MailBlock::list($items);
        }

        return $blocks;
    }

    /** What follows the last " : " is the answer one looks for: in bold, unless it is a link. */
    private function item(string $line): string
    {
        return (string) preg_replace('/^(.+) : ([^:]+)$/u', '$1 : <strong>$2</strong>', $this->inline($line));
    }

    /**
     * The text is wrapped by hand around 80 characters: a long line followed by another is one
     * sentence, joined back so the mail client wraps it. Short lines (a name, an email, a
     * phone) keep their line break.
     *
     * @param list<string> $lines
     */
    private function paragraph(array $lines): string
    {
        $html = '';

        foreach ($lines as $index => $line) {
            if ($index > 0) {
                $html .= mb_strlen($lines[$index - 1]) >= self::WRAPPED ? ' ' : '<br>';
            }
            $html .= $this->inline($line);
        }

        return $html;
    }

    /**
     * Escapes a line, then turns the links to the site left inside a sentence into links.
     * Any other address stays plain text: a visitor's message must not bring clickable links
     * into an email the site sends.
     */
    private function inline(string $line): string
    {
        $html = htmlspecialchars($line, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $site = preg_quote(htmlspecialchars(rtrim($this->frontUrl, '/'), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), '#');

        return (string) preg_replace('#'.$site.'(?:/[^\s<]*)?#', '<a href="$0" style="color:#1d6f97">$0</a>', $html);
    }

    private static function label(string $url): string
    {
        $path = (string) parse_url($url, \PHP_URL_PATH);

        foreach (self::BUTTONS as $pattern => $label) {
            if (1 === preg_match($pattern, $path)) {
                return $label;
            }
        }

        return self::OTHER_BUTTON;
    }
}

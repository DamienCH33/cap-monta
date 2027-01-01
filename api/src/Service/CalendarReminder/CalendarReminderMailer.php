<?php

declare(strict_types=1);

namespace App\Service\CalendarReminder;

use App\Entity\Accommodation;
use App\Entity\User;
use App\I18n\Locales;
use App\I18n\Translator;
use App\Service\Mail\MailComposer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;

/** The monthly reminder, in the owner's language. Plain text; MailComposer adds the HTML version. */
final readonly class CalendarReminderMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private MailComposer $composer,
        private Translator $translator,
        #[Autowire('%app.front_url%')] private string $frontUrl,
    ) {
    }

    /**
     * At least one of the two lists is not empty.
     *
     * @param list<Accommodation> $stale    his online listings whose calendar has expired
     * @param list<Accommodation> $unpriced his online listings without any rate to come
     */
    public function remind(User $owner, array $stale, array $unpriced, string $key): void
    {
        $locale = $owner->getLocale();
        $site = $this->frontUrl.Locales::pathPrefix($locale);
        $link = $site.'/calendrier-a-jour/'.$key;
        $subject = match (true) {
            [] === $unpriced => $this->t('Votre calendrier est-il à jour ?', $locale),
            [] === $stale => $this->t('Ajoutez vos tarifs', $locale),
            default => $this->t('Votre calendrier et vos tarifs', $locale),
        };

        $this->mailer->send($this->composer->compose(
            $owner->getEmail(),
            $subject.' — Cap Monta',
            implode("\n\n", [
                $this->t('Bonjour %name%,', $locale, ['%name%' => $owner->getDisplayName()]),
                ...$this->aboutCalendars($stale, $link, $site, $locale),
                ...$this->aboutRates($unpriced, $site, $locale),
                $this->t('Vous ne voulez plus de ce rappel mensuel ? Arrêtez-le ici :', $locale)."\n".$link.'/arreter',
                'Cap Monta',
            ]),
            $locale,
        ));
    }

    /**
     * @param list<Accommodation> $homes
     *
     * @return list<string> its paragraphs
     */
    private function aboutCalendars(array $homes, string $link, string $site, string $locale): array
    {
        if ([] === $homes) {
            return [];
        }

        return [
            \count($homes) > 1
                ? $this->t("Ces annonces n'affichent plus le badge « Calendrier à jour » : leur calendrier\nn'a pas été vérifié depuis plus de 30 jours.", $locale)
                : $this->t("Votre annonce n'affiche plus le badge « Calendrier à jour » : son calendrier\nn'a pas été vérifié depuis plus de 30 jours.", $locale),
            ...self::titles($homes, $locale),
            $this->t("Rien n'a changé ? Confirmez-le en un clic, sans vous connecter :", $locale),
            $link,
            $this->t('Des dates ont été louées ou libérées ? Mettez votre calendrier à jour :', $locale),
            self::page($homes, 'calendrier', $site),
        ];
    }

    /**
     * @param list<Accommodation> $homes
     *
     * @return list<string> its paragraphs
     */
    private function aboutRates(array $homes, string $site, string $locale): array
    {
        if ([] === $homes) {
            return [];
        }

        return [
            \count($homes) > 1
                ? $this->t("Ces annonces sont en ligne sans aucun tarif à venir : les vacanciers ne peuvent\nni les comparer, ni connaître le prix de leur séjour.", $locale)
                : $this->t("Votre annonce est en ligne sans aucun tarif à venir : les vacanciers ne peuvent\nni la comparer, ni connaître le prix de leur séjour.", $locale),
            ...self::titles($homes, $locale),
            $this->t('Une période et un prix, à la semaine ou à la nuit, suffisent pour commencer :', $locale),
            self::page($homes, 'tarifs', $site),
        ];
    }

    /**
     * One paragraph each: MailComposer joins the lines of a paragraph.
     *
     * @param list<Accommodation> $homes
     *
     * @return list<string>
     */
    private static function titles(array $homes, string $locale): array
    {
        return array_map(static fn (Accommodation $home): string => '- '.$home->title($locale), $homes);
    }

    /**
     * One listing: straight to its page. Several: his space lists them.
     *
     * @param non-empty-list<Accommodation> $homes
     */
    private static function page(array $homes, string $page, string $site): string
    {
        return 1 === \count($homes)
            ? $site.'/mon-espace/logements/'.$homes[0]->getSlug().'/'.$page
            : $site.'/mon-espace';
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function t(string $text, string $locale, array $parameters = []): string
    {
        return $this->translator->trans($text, $parameters, $locale);
    }
}

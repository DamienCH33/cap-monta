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
     * @param non-empty-list<Accommodation> $homes his online listings whose calendar has expired
     */
    public function remind(User $owner, array $homes, string $key): void
    {
        $locale = $owner->getLocale();
        $site = $this->frontUrl.Locales::pathPrefix($locale);
        $link = $site.'/calendrier-a-jour/'.$key;
        // A blank line between them: MailComposer joins the lines of a paragraph.
        $lines = implode("\n\n", array_map(
            static fn (Accommodation $home): string => '- '.$home->title($locale),
            $homes,
        ));
        $why = \count($homes) > 1
            ? $this->t("Ces annonces n'affichent plus le badge « Calendrier à jour » : leur calendrier\nn'a pas été vérifié depuis plus de 30 jours.", $locale)
            : $this->t("Votre annonce n'affiche plus le badge « Calendrier à jour » : son calendrier\nn'a pas été vérifié depuis plus de 30 jours.", $locale);
        // One listing: straight to its calendar. Several: his space lists them, the oldest first.
        $edit = 1 === \count($homes)
            ? $site.'/mon-espace/logements/'.$homes[0]->getSlug().'/calendrier'
            : $site.'/mon-espace';

        $this->mailer->send($this->composer->compose(
            $owner->getEmail(),
            $this->t('Votre calendrier est-il à jour ?', $locale).' — Cap Monta',
            <<<TXT
                {$this->t('Bonjour %name%,', $locale, ['%name%' => $owner->getDisplayName()])}

                {$why}

                {$lines}

                {$this->t("Rien n'a changé ? Confirmez-le en un clic, sans vous connecter :", $locale)}

                {$link}

                {$this->t('Des dates ont été louées ou libérées ? Mettez votre calendrier à jour :', $locale)}

                {$edit}

                {$this->t('Vous ne voulez plus de ce rappel mensuel ? Arrêtez-le ici :', $locale)}
                {$link}/arreter

                Cap Monta
                TXT,
            $locale,
        ));
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function t(string $text, string $locale, array $parameters = []): string
    {
        return $this->translator->trans($text, $parameters, $locale);
    }
}

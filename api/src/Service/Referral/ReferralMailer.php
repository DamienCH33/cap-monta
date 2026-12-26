<?php

declare(strict_types=1);

namespace App\Service\Referral;

use App\Entity\User;
use App\I18n\Locales;
use App\I18n\Translator;
use App\Service\Mail\MailComposer;
use App\Service\Mail\MailFormat;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Tells both owners that they are put forward. Neither email names the other owner: he may not
 * want it known that he rents out.
 */
final readonly class ReferralMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private MailComposer $composer,
        private Translator $translator,
        #[Autowire('%app.front_url%')] private string $frontUrl,
    ) {
    }

    public function thankReferrer(User $owner): void
    {
        $this->send($owner, $this->t('Un propriétaire que vous avez invité vient de publier son annonce. Merci !', $owner->getLocale()));
    }

    public function welcomeReferred(User $owner): void
    {
        $this->send($owner, $this->t('Votre première annonce est en ligne, et vous êtes venu sur invitation. Bienvenue !', $owner->getLocale()));
    }

    private function send(User $owner, string $why): void
    {
        $until = $owner->getFeaturedUntil();

        if (null === $until) {
            return;
        }

        $locale = $owner->getLocale();
        $what = $this->t("Votre annonce est mise en avant sur la page d'accueil jusqu'au %until%.\nElle porte la mention « Mis en avant », et il n'y a rien à payer.", $locale, ['%until%' => MailFormat::date($until, $locale)]);
        $more = $this->t('Vous connaissez un autre propriétaire ? Votre lien d’invitation est dans votre espace :', $locale);
        $site = $this->frontUrl.Locales::pathPrefix($locale);

        $this->mailer->send($this->composer->compose(
            $owner->getEmail(),
            $this->t('Votre annonce est mise en avant', $locale).' — Cap Monta',
            <<<TXT
                {$this->t('Bonjour %name%,', $locale, ['%name%' => $owner->getDisplayName()])}

                {$why}

                {$what}

                {$more}

                {$site}/mon-espace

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

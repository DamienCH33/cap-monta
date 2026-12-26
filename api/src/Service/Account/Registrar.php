<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Dto\RegistrationRequest;
use App\Entity\User;
use App\Enum\HeardFrom;
use App\I18n\Translator;
use App\Reference\TermsOfUse;
use App\Repository\UserRepository;
use App\Service\Referral\ReferralDesk;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class Registrar
{
    public function __construct(
        private Translator $translator,
        private UserRepository $users,
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hasher,
        private AccountMailer $mailer,
        private ClockInterface $clock,
        private ReferralDesk $referrals,
    ) {
    }

    /**
     * Ne dit jamais à l'appelant ce qui s'est passé : c'est la boîte mail
     * du titulaire de l'adresse qui reçoit l'information, pas la réponse HTTP.
     */
    public function register(RegistrationRequest $request): void
    {
        // Une adresse email n'est pas sensible à la casse : sans ça,
        // Damien@example.com et damien@example.com deviennent deux comptes.
        $email = mb_strtolower(trim($request->email));

        if (null !== $existing = $this->users->findOneBy(['email' => $email])) {
            // Le même travail que pour une vraie inscription : sans ce hachage, l'adresse déjà
            // inscrite répondait vingt fois plus vite, et le chronomètre trahissait le compte.
            $this->hasher->hashPassword(new User($email, 'x'), $request->password);
            $this->mailer->sendAlreadyRegistered($email, $existing->getLocale());

            return;
        }

        $user = new User($email, trim($request->displayName));
        // La langue de la page d'inscription : celle des emails qu'il recevra.
        $user->setLocale($this->translator->locale());
        $user->setPassword($this->hasher->hashPassword($user, $request->password));
        $referrer = $this->referrals->referrer($request->referrer);
        $user->setReferredBy($referrer);
        $user->setHeardFrom(match (true) {
            null !== $request->heardFrom => HeardFrom::tryFrom($request->heardFrom),
            // Venu par le lien d'un propriétaire : la réponse est connue.
            null !== $referrer => HeardFrom::OtherOwner,
            default => null,
        });
        $user->acceptTerms(TermsOfUse::VERSION, $this->clock->now());
        $user->allowSocialPhotos($request->socialPhotos, $this->clock->now());

        $this->em->persist($user);
        $this->em->flush();

        $this->mailer->sendVerificationLink($user);
    }
}

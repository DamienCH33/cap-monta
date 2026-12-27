<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\HeardFrom;
use Symfony\Component\Validator\Constraints as Assert;

final class RegistrationRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Indiquez votre adresse email.')]
        #[Assert\Email(message: 'Cette adresse email ne semble pas valide.')]
        #[Assert\Length(max: 180)]
        public string $email = '',

        #[Assert\NotBlank(message: 'Indiquez le nom à afficher sur votre annonce.')]
        #[Assert\Length(
            min: 2,
            max: 80,
            minMessage: 'Ce nom est trop court.',
            maxMessage: 'Ce nom ne peut pas dépasser {{ limit }} caractères.',
        )]
        // Repris dans « Bonjour … » des emails : ni lien ni retour à la ligne (hameçonnage).
        #[Assert\Regex(
            pattern: '/^(?!.*(?:https?:|www\.|:\/\/))[^\r\n\t<>]+$/iu',
            message: 'Indiquez seulement un nom, sans lien ni retour à la ligne.',
        )]
        public string $displayName = '',

        #[Assert\NotBlank(message: 'Choisissez un mot de passe.')]
        #[Assert\Length(
            min: 10,
            max: 4096,
            minMessage: 'Votre mot de passe doit faire au moins {{ limit }} caractères.',
        )]
        #[Assert\NotCompromisedPassword(
            message: 'Ce mot de passe apparaît dans des fuites de données connues. Choisissez-en un autre.',
            skipOnError: true,
        )]
        public string $password = '',

        /** « Comment avez-vous connu Cap Monta ? » : facultatif. */
        #[Assert\Choice(callback: [self::class, 'heardFromChoices'], message: 'Choisissez une réponse dans la liste.')]
        public ?string $heardFrom = null,

        #[Assert\IsTrue(message: 'Acceptez les conditions générales pour créer votre compte.')]
        public bool $termsAccepted = false,

        /** Ses photos sur les réseaux de Cap Monta : un accord à part, jamais obligatoire. */
        public bool $socialPhotos = false,

        /** Le code du propriétaire qui l'invite (?parrain=…). Inconnu, il est ignoré. */
        #[Assert\Length(max: 40)]
        public ?string $referrer = null,
    ) {
    }

    /**
     * @return list<string>
     */
    public static function heardFromChoices(): array
    {
        return array_map(static fn (HeardFrom $choice): string => $choice->value, HeardFrom::cases());
    }
}

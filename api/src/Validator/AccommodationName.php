<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\Accommodation;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The name an owner gives his home ("Le petit nid des Pins"): short, and shown everywhere the
 * home is, in emails too. Letters, digits and plain punctuation only, so that it can hold no
 * link; phone numbers and emails are refused as in every public text.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class AccommodationName extends Assert\Compound
{
    /**
     * @param array<string, mixed> $options
     *
     * @return list<Constraint>
     */
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Length(
                min: Accommodation::MIN_NAME_LENGTH,
                max: Accommodation::MAX_NAME_LENGTH,
                normalizer: [Accommodation::class, 'normalizeName'],
                minMessage: 'Le nom du logement doit faire au moins {{ limit }} caractères.',
                maxMessage: 'Le nom du logement ne peut pas dépasser {{ limit }} caractères.',
            ),
            new Assert\Regex(
                pattern: "/^[\p{L}\p{N}][\p{L}\p{M}\p{N} '’,&\-]*$/u",
                normalizer: [Accommodation::class, 'normalizeName'],
                message: 'Le nom du logement accepte seulement les lettres, les chiffres, les espaces, les apostrophes, les tirets, les virgules et « & ».',
            ),
            new NoContactDetails(),
        ];
    }
}

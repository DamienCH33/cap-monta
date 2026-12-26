<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * An owner registered before the current terms accepts them. The photos on social networks
 * are a separate choice, never needed to accept.
 */
final class AcceptTermsRequest
{
    public function __construct(
        #[Assert\IsTrue(message: 'Acceptez les conditions générales pour continuer.')]
        public bool $termsAccepted = false,
        public bool $socialPhotos = false,
    ) {
    }
}

<?php

namespace App;

use App\Doctrine\EncryptedTextType;
use App\Security\FieldCipher;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Every date of the site is a date at the resorts: "today" changes at midnight in France,
     * not at midnight UTC (the server's clock on Railway).
     *
     * Doctrine builds its column types without the container: the cipher of the encrypted ones
     * is handed over here.
     */
    public function boot(): void
    {
        date_default_timezone_set('Europe/Paris');

        parent::boot();

        EncryptedTextType::useCipher(fn (): FieldCipher => $this->getContainer()->get(FieldCipher::class));
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}

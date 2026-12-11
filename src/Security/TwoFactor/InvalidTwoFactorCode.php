<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

final class InvalidTwoFactorCode extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Code invalide : saisissez les 6 chiffres affichés par votre application.');
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Security\NewPassword;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<NewPassword>
 */
final class AccountAccessType extends AbstractType
{
    public function getParent(): string
    {
        return NewPasswordType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['password_label' => 'Mot de passe initial']);
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\PromoCode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<PromoCode>
 */
final class PromoCodeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code', TextType::class, [
                'label' => 'Code',
                'disabled' => $options['code_locked'],
                'help' => $options['code_locked'] ? 'Le code a déjà servi : il ne peut plus être modifié.' : 'En majuscules, sans espace (ex. BIENVENUE10).',
            ])
            ->add('description', TextType::class, ['label' => 'Description interne', 'required' => false])
            ->add('discountPercent', IntegerType::class, ['label' => 'Remise en %', 'required' => false, 'attr' => ['min' => 1, 'max' => 100]])
            ->add('discountCents', MoneyType::class, ['label' => 'ou remise en euros', 'required' => false, 'divisor' => 100, 'input' => 'integer', 'currency' => 'EUR'])
            ->add('validFrom', DateType::class, ['label' => 'Valable à partir du', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('validUntil', DateType::class, ['label' => 'Valable jusqu\'au (inclus)', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('maxUses', IntegerType::class, ['label' => 'Utilisations maximales', 'required' => false, 'help' => 'Vide : illimité.', 'attr' => ['min' => 1]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PromoCode::class, 'code_locked' => false]);
        $resolver->setAllowedTypes('code_locked', 'bool');
    }
}

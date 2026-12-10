<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BusinessAccount;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<BusinessAccount>
 */
final class BusinessAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Raison sociale'])
            ->add('billingEmail', EmailType::class, ['label' => 'E-mail de facturation'])
            ->add('billingAddress', TextareaType::class, ['label' => 'Adresse de facturation', 'attr' => ['rows' => 3]])
            ->add('siret', TextType::class, ['label' => 'SIRET', 'required' => false])
            ->add('vatNumber', TextType::class, ['label' => 'N° de TVA intracommunautaire', 'required' => false])
            ->add('paymentTermDays', IntegerType::class, ['label' => 'Délai de paiement (jours)', 'attr' => ['min' => 0, 'max' => 60]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BusinessAccount::class]);
    }
}

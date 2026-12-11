<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BusinessAccount;
use App\Entity\Customer;
use App\Repository\BusinessAccountRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Customer>
 */
final class CustomerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, ['label' => 'Prénom'])
            ->add('lastName', TextType::class, ['label' => 'Nom'])
            ->add('email', EmailType::class, ['label' => 'E-mail'])
            ->add('phone', TelType::class, ['label' => 'Téléphone'])
            ->add('company', TextType::class, ['label' => 'Société', 'required' => false])
            ->add('smsNotifications', CheckboxType::class, ['label' => 'Accepte les SMS (chauffeur affecté, rappel, annulation)', 'required' => false])
            ->add('businessAccount', EntityType::class, [
                'label' => 'Compte entreprise',
                'class' => BusinessAccount::class,
                'query_builder' => static fn (BusinessAccountRepository $r) => $r->createQueryBuilder('b')->orderBy('b.name'),
                'required' => false,
                'placeholder' => 'Aucun : une facture par course',
                'help' => 'Les courses d\'un client rattaché sont facturées au compte entreprise, en une facture mensuelle.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Customer::class]);
    }
}

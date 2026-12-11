<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Customer;
use App\Quoting\QuoteRequest;
use App\Repository\CustomerRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<QuoteRequest>
 */
final class QuoteRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('customer', EntityType::class, [
                'label' => 'Client existant',
                'class' => Customer::class,
                'query_builder' => static fn (CustomerRepository $r) => $r->createQueryBuilder('c')->orderBy('c.lastName'),
                'placeholder' => 'Nouveau prospect (saisir ci-dessous)',
                'required' => false,
            ])
            ->add('firstName', TextType::class, ['label' => 'Prénom', 'required' => false])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'required' => false])
            ->add('email', EmailType::class, ['label' => 'E-mail', 'required' => false])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('company', TextType::class, ['label' => 'Société', 'required' => false]);

        TripFields::add($builder);

        $builder->add('validityDays', IntegerType::class, [
            'label' => 'Validité (jours)',
            'attr' => ['min' => 1, 'max' => 60],
            'help' => 'Le devis expire au plus tard 2 heures avant la prise en charge.',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => QuoteRequest::class]);
    }
}

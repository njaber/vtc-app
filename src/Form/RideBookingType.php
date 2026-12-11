<?php

declare(strict_types=1);

namespace App\Form;

use App\Booking\RideBooking;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RideBooking>
 */
final class RideBookingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_customer']) {
            $builder->add('customer', EntityType::class, [
                'label' => 'Client',
                'class' => Customer::class,
                'query_builder' => static fn (CustomerRepository $r) => $r->createQueryBuilder('c')->orderBy('c.lastName'),
                'placeholder' => 'Choisir un client',
            ]);
        }

        TripFields::add($builder);
        $builder->add('promoCode', TextType::class, ['label' => 'Code promo', 'required' => false, 'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RideBooking::class,
            'with_customer' => true,
        ]);
        $resolver->setAllowedTypes('with_customer', 'bool');
    }
}

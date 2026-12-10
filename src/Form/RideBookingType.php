<?php

declare(strict_types=1);

namespace App\Form;

use App\Booking\RideBooking;
use App\Entity\Customer;
use App\Entity\VehicleCategory;
use App\Repository\CustomerRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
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

        $builder
            ->add('pickupAddress', TextType::class, ['label' => 'Adresse de prise en charge'])
            ->add('dropoffAddress', TextType::class, ['label' => 'Adresse de destination'])
            ->add('pickupAt', DateTimeType::class, [
                'label' => 'Date et heure',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('distanceKm', NumberType::class, [
                'label' => 'Distance (km)',
                'scale' => 1,
                'html5' => true,
                'attr' => ['step' => '0.1', 'min' => '0.1'],
            ])
            ->add('toAirport', CheckboxType::class, ['label' => 'Transfert aéroport (forfait)', 'required' => false])
            ->add('vehicleCategory', EnumType::class, [
                'label' => 'Gamme de véhicule',
                'class' => VehicleCategory::class,
                'choice_label' => static fn (VehicleCategory $category) => \sprintf('%s (%d places)', $category->label(), $category->seats()),
            ])
            ->add('passengers', IntegerType::class, ['label' => 'Passagers', 'attr' => ['min' => 1, 'max' => VehicleCategory::maxSeats()]])
            ->add('notes', TextareaType::class, ['label' => 'Remarques', 'required' => false])
            ->add('promoCode', TextType::class, ['label' => 'Code promo', 'required' => false, 'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false']]);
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

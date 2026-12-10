<?php

declare(strict_types=1);

namespace App\Form;

use App\Booking\RideSeriesRequest;
use App\Entity\VehicleCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RideSeriesRequest>
 */
final class RideSeriesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('pickupAddress', TextType::class, ['label' => 'Adresse de prise en charge'])
            ->add('dropoffAddress', TextType::class, ['label' => 'Adresse de destination'])
            ->add('distanceKm', NumberType::class, ['label' => 'Distance (km)', 'scale' => 1, 'html5' => true, 'attr' => ['step' => '0.1', 'min' => '0.1']])
            ->add('toAirport', CheckboxType::class, ['label' => 'Transfert aéroport (forfait)', 'required' => false])
            ->add('vehicleCategory', EnumType::class, [
                'label' => 'Gamme de véhicule',
                'class' => VehicleCategory::class,
                'choice_label' => static fn (VehicleCategory $category) => \sprintf('%s (%d places)', $category->label(), $category->seats()),
            ])
            ->add('passengers', IntegerType::class, ['label' => 'Passagers', 'attr' => ['min' => 1, 'max' => VehicleCategory::maxSeats()]])
            ->add('weekdays', ChoiceType::class, [
                'label' => 'Jours',
                'choices' => ['Lundi' => 1, 'Mardi' => 2, 'Mercredi' => 3, 'Jeudi' => 4, 'Vendredi' => 5, 'Samedi' => 6, 'Dimanche' => 7],
                'multiple' => true,
                'expanded' => true,
            ])
            ->add('time', TimeType::class, ['label' => 'Heure de prise en charge', 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('startsOn', DateType::class, ['label' => 'À partir du', 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('endsOn', DateType::class, ['label' => 'Jusqu\'au (facultatif)', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('notes', TextareaType::class, ['label' => 'Remarques', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RideSeriesRequest::class]);
    }
}

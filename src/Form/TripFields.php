<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\VehicleCategory;
use App\Pricing\Trip;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class TripFields
{
    /**
     * @template T
     *
     * @param FormBuilderInterface<T> $builder
     */
    public static function add(FormBuilderInterface $builder): void
    {
        $builder
            ->add('pickupAddress', TextType::class, ['label' => 'Adresse de prise en charge'])
            ->add('stops', CollectionType::class, [
                'label' => 'Arrêts intermédiaires',
                'entry_type' => TextType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'error_bubbling' => false,
                'prototype' => true,
                'required' => false,
                'help' => \sprintf('%d au plus, facturés en supplément.', Trip::MAX_STOPS),
            ])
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
            ->add('notes', TextareaType::class, ['label' => 'Remarques', 'required' => false]);
    }
}

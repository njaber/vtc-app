<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Vehicle;
use App\Entity\VehicleCategory;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Vehicle>
 */
final class VehicleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('model', TextType::class, ['label' => 'Modèle'])
            ->add('licensePlate', TextType::class, ['label' => 'Immatriculation', 'attr' => ['placeholder' => 'AB-123-CD']])
            ->add('category', EnumType::class, [
                'label' => 'Gamme',
                'class' => VehicleCategory::class,
                'choice_label' => static fn (VehicleCategory $category) => \sprintf('%s (%d places)', $category->label(), $category->seats()),
            ])
            ->add('mileageKm', IntegerType::class, ['label' => 'Kilométrage', 'required' => false, 'attr' => ['min' => 0]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Vehicle::class]);
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\MaintenanceType;
use App\Fleet\MaintenanceData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<MaintenanceData>
 */
final class MaintenanceDataType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, [
                'label' => 'Intervention',
                'class' => MaintenanceType::class,
                'choice_label' => static fn (MaintenanceType $type) => $type->label(),
                'placeholder' => 'Choisir',
            ])
            ->add('dueOn', DateType::class, [
                'label' => 'À faire avant le',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('dueKm', IntegerType::class, [
                'label' => 'Ou à (km)',
                'required' => false,
                'attr' => ['min' => 0],
            ])
            ->add('notes', TextType::class, [
                'label' => 'Remarque',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MaintenanceData::class]);
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Dispatch\UnavailabilityRequest;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<UnavailabilityRequest>
 */
final class UnavailabilityRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('startsAt', DateTimeType::class, ['label' => 'Du', 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('endsAt', DateTimeType::class, ['label' => 'Au', 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('reason', TextType::class, ['label' => 'Motif (facultatif)', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => UnavailabilityRequest::class]);
    }
}

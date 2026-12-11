<?php

declare(strict_types=1);

namespace App\Form;

use App\Compliance\DriverDocumentData;
use App\Entity\DriverDocumentType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<DriverDocumentData>
 */
final class DriverDocumentDataType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, [
                'label' => 'Document',
                'class' => DriverDocumentType::class,
                'choice_label' => static fn (DriverDocumentType $type) => $type->label(),
                'placeholder' => 'Choisir',
            ])
            ->add('expiresOn', DateType::class, [
                'label' => 'Valable jusqu\'au',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('file', FileType::class, [
                'label' => 'Justificatif (PDF, JPEG ou PNG, 5 Mo max.)',
                'required' => false,
                'attr' => ['accept' => 'application/pdf,image/jpeg,image/png'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DriverDocumentData::class]);
    }
}

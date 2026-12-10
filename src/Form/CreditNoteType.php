<?php

declare(strict_types=1);

namespace App\Form;

use App\Billing\CreditNoteData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CreditNoteData>
 */
final class CreditNoteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reason', TextareaType::class, [
            'label' => 'Motif de l\'annulation',
            'attr' => ['rows' => 2, 'placeholder' => 'Course facturée par erreur, geste commercial…'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CreditNoteData::class]);
    }
}

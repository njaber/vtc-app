<?php

declare(strict_types=1);

namespace App\Form;

use App\Billing\RideExpenseData;
use App\Entity\RideExpenseType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RideExpenseData>
 */
final class RideExpenseDataType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, [
                'label' => 'Frais',
                'class' => RideExpenseType::class,
                'choice_label' => static fn (RideExpenseType $type) => $type->label(),
                'placeholder' => 'Choisir',
            ])
            ->add('amountCents', MoneyType::class, [
                'label' => 'Montant TTC',
                'divisor' => 100,
                'input' => 'integer',
            ])
            ->add('description', TextType::class, [
                'label' => 'Précision',
                'required' => false,
                'attr' => ['placeholder' => 'Ex. : A1 Senlis'],
            ])
            ->add('receipt', FileType::class, [
                'label' => 'Justificatif (PDF, JPEG ou PNG, 5 Mo max.)',
                'attr' => ['accept' => 'application/pdf,image/jpeg,image/png'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RideExpenseData::class]);
    }
}

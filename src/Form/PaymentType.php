<?php

declare(strict_types=1);

namespace App\Form;

use App\Billing\PaymentData;
use App\Entity\PaymentMethod;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<PaymentData>
 */
final class PaymentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('amountCents', MoneyType::class, [
                'label' => 'Montant',
                'currency' => 'EUR',
                'divisor' => 100,
                'input' => 'integer',
            ])
            ->add('method', EnumType::class, [
                'label' => 'Moyen de paiement',
                'class' => PaymentMethod::class,
                'choices' => array_values(array_filter(PaymentMethod::cases(), static fn (PaymentMethod $m) => $m->isManual())),
                'choice_label' => static fn (PaymentMethod $m) => $m->label(),
            ])
            ->add('paidAt', DateType::class, [
                'label' => 'Date du paiement',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('reference', TextType::class, ['label' => 'Référence (facultatif)', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PaymentData::class]);
    }
}

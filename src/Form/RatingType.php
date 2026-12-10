<?php

declare(strict_types=1);

namespace App\Form;

use App\Rating\RatingData;
use App\Rating\RideRating;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RatingData>
 */
final class RatingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $stars = range(RideRating::MAX_STARS, 1);

        $builder
            ->add('stars', ChoiceType::class, [
                'label' => 'Votre note',
                'choices' => array_combine(array_map(static fn (int $n) => str_repeat('★', $n).str_repeat('☆', RideRating::MAX_STARS - $n), $stars), $stars),
                'expanded' => true,
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Un commentaire pour nous aider à progresser ?',
                'required' => false,
                'attr' => ['rows' => 3],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RatingData::class]);
    }
}

<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Driver;
use App\Entity\VehicleCategory;
use App\Repository\DriverRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * @extends AbstractType<array{driver: ?Driver}>
 */
final class AssignDriverType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $category = $options['category'];
        if (!$category instanceof VehicleCategory) {
            throw new \LogicException('Option « category » manquante.');
        }

        $builder->add('driver', EntityType::class, [
            'label' => 'Chauffeur',
            'class' => Driver::class,
            'query_builder' => static fn (DriverRepository $r) => $r->activeQueryBuilder($category),
            'placeholder' => \sprintf('Choisir un chauffeur (%s)', mb_strtolower($category->label())),
            'constraints' => [new NotNull(message: 'Choisissez un chauffeur.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('category');
        $resolver->setAllowedTypes('category', VehicleCategory::class);
    }
}

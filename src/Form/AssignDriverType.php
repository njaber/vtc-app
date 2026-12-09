<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Driver;
use App\Repository\DriverRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * @extends AbstractType<array{driver: ?Driver}>
 */
final class AssignDriverType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('driver', EntityType::class, [
            'label' => 'Chauffeur',
            'class' => Driver::class,
            'query_builder' => static fn (DriverRepository $r) => $r->activeQueryBuilder(),
            'placeholder' => 'Choisir un chauffeur',
            'constraints' => [new NotNull(message: 'Choisissez un chauffeur.')],
        ]);
    }
}

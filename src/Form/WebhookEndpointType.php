<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\WebhookEventType;
use App\Webhook\WebhookEndpointData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<WebhookEndpointData>
 */
final class WebhookEndpointType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('url', UrlType::class, [
                'label' => 'Adresse de réception',
                'default_protocol' => null,
                'attr' => ['placeholder' => 'https://exemple.fr/webhooks/vtc'],
            ])
            ->add('description', TextType::class, ['label' => 'Description', 'required' => false])
            ->add('events', EnumType::class, [
                'label' => 'Événements',
                'class' => WebhookEventType::class,
                'choices' => WebhookEventType::subscribable(),
                'choice_label' => static fn (WebhookEventType $type): string => $type->label(),
                'multiple' => true,
                'expanded' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => WebhookEndpointData::class]);
    }
}

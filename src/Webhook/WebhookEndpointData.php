<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Entity\WebhookEventType;
use Symfony\Component\Validator\Constraints as Assert;

final class WebhookEndpointData
{
    #[Assert\NotBlank(message: 'Indiquez l\'adresse qui recevra les événements.')]
    #[Assert\Length(max: 255)]
    #[Assert\Url(message: 'Adresse invalide : elle doit commencer par https://.', protocols: ['https'], requireTld: true)]
    public ?string $url = null;

    #[Assert\Length(max: 120)]
    public ?string $description = null;

    /** @var list<WebhookEventType> */
    #[Assert\Count(min: 1, minMessage: 'Choisissez au moins un événement.')]
    public array $events = [];
}

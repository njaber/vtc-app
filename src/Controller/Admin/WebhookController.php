<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\ManagesWebhooks;
use App\Entity\User;
use App\Entity\WebhookDelivery;
use App\Entity\WebhookEndpoint;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookEndpointRepository;
use App\Webhook\WebhookEndpoints;
use App\Webhook\WebhookPublisher;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/admin/webhooks')]
final class WebhookController extends AbstractController
{
    use ManagesWebhooks;

    #[Route('', name: 'webhook_index', methods: ['GET', 'POST'])]
    public function index(Request $request, #[CurrentUser] User $user, WebhookEndpointRepository $repository, WebhookEndpoints $endpoints): Response
    {
        return $this->renderWebhookIndex($request, $user, true, $repository, $endpoints);
    }

    #[Route('/{id}', name: 'webhook_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(WebhookEndpoint $endpoint, WebhookDeliveryRepository $deliveries): Response
    {
        return $this->renderWebhookShow($endpoint, $deliveries);
    }

    #[Route('/{id}/tester', name: 'webhook_ping', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function ping(Request $request, WebhookEndpoint $endpoint, WebhookPublisher $publisher): Response
    {
        return $this->pingWebhook($request, $endpoint, $publisher);
    }

    #[Route('/{id}/reactiver', name: 'webhook_enable', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function enable(Request $request, WebhookEndpoint $endpoint, WebhookEndpoints $endpoints): Response
    {
        return $this->enableWebhook($request, $endpoint, $endpoints);
    }

    #[Route('/{id}/livraisons/{delivery}/renvoyer', name: 'webhook_redeliver', requirements: ['id' => Requirement::DIGITS, 'delivery' => Requirement::DIGITS], methods: ['POST'])]
    public function redeliver(Request $request, WebhookEndpoint $endpoint, #[MapEntity(id: 'delivery')] WebhookDelivery $delivery, WebhookPublisher $publisher): Response
    {
        return $this->redeliverWebhook($request, $endpoint, $delivery, $publisher);
    }

    #[Route('/{id}/supprimer', name: 'webhook_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function delete(Request $request, WebhookEndpoint $endpoint, WebhookEndpoints $endpoints): Response
    {
        return $this->deleteWebhook($request, $endpoint, $endpoints);
    }

    private function webhookRoutePrefix(): string
    {
        return 'webhook';
    }

    private function webhookLayout(): string
    {
        return 'admin/layout.html.twig';
    }
}

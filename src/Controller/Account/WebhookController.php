<?php

declare(strict_types=1);

namespace App\Controller\Account;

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

#[Route('/mon-compte/webhooks')]
final class WebhookController extends AbstractController
{
    use ManagesWebhooks;

    #[Route('', name: 'account_webhook_index', methods: ['GET', 'POST'])]
    public function index(Request $request, #[CurrentUser] User $user, WebhookEndpointRepository $repository, WebhookEndpoints $endpoints): Response
    {
        return $this->renderWebhookIndex($request, $user, false, $repository, $endpoints);
    }

    #[Route('/{id}', name: 'account_webhook_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(WebhookEndpoint $endpoint, #[CurrentUser] User $user, WebhookDeliveryRepository $deliveries): Response
    {
        $this->ensureOwner($endpoint, $user);

        return $this->renderWebhookShow($endpoint, $deliveries);
    }

    #[Route('/{id}/tester', name: 'account_webhook_ping', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function ping(Request $request, WebhookEndpoint $endpoint, #[CurrentUser] User $user, WebhookPublisher $publisher): Response
    {
        $this->ensureOwner($endpoint, $user);

        return $this->pingWebhook($request, $endpoint, $publisher);
    }

    #[Route('/{id}/reactiver', name: 'account_webhook_enable', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function enable(Request $request, WebhookEndpoint $endpoint, #[CurrentUser] User $user, WebhookEndpoints $endpoints): Response
    {
        $this->ensureOwner($endpoint, $user);

        return $this->enableWebhook($request, $endpoint, $endpoints);
    }

    #[Route('/{id}/livraisons/{delivery}/renvoyer', name: 'account_webhook_redeliver', requirements: ['id' => Requirement::DIGITS, 'delivery' => Requirement::DIGITS], methods: ['POST'])]
    public function redeliver(Request $request, WebhookEndpoint $endpoint, #[CurrentUser] User $user, #[MapEntity(id: 'delivery')] WebhookDelivery $delivery, WebhookPublisher $publisher): Response
    {
        $this->ensureOwner($endpoint, $user);

        return $this->redeliverWebhook($request, $endpoint, $delivery, $publisher);
    }

    #[Route('/{id}/supprimer', name: 'account_webhook_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function delete(Request $request, WebhookEndpoint $endpoint, #[CurrentUser] User $user, WebhookEndpoints $endpoints): Response
    {
        $this->ensureOwner($endpoint, $user);

        return $this->deleteWebhook($request, $endpoint, $endpoints);
    }

    private function ensureOwner(WebhookEndpoint $endpoint, User $user): void
    {
        if ($endpoint->getOwner() !== $user) {
            throw $this->createNotFoundException();
        }
    }

    private function webhookRoutePrefix(): string
    {
        return 'account_webhook';
    }

    private function webhookLayout(): string
    {
        return 'site/layout.html.twig';
    }
}

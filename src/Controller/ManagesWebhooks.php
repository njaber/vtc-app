<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\WebhookDelivery;
use App\Entity\WebhookEndpoint;
use App\Form\WebhookEndpointType;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookEndpointRepository;
use App\Webhook\WebhookEndpointData;
use App\Webhook\WebhookEndpoints;
use App\Webhook\WebhookPublisher;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

trait ManagesWebhooks
{
    private const string WEBHOOK_TOKEN = 'webhook-action';

    abstract private function webhookRoutePrefix(): string;

    abstract private function webhookLayout(): string;

    private function renderWebhookIndex(Request $request, User $owner, bool $all, WebhookEndpointRepository $repository, WebhookEndpoints $endpoints): Response
    {
        $data = new WebhookEndpointData();
        $form = $this->createForm(WebhookEndpointType::class, $data)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $endpoint = $endpoints->create($owner, $data);
                $this->addFlash('webhook_secret', $endpoint->getSecret());

                return $this->redirectToRoute($this->webhookRoutePrefix().'_show', ['id' => $endpoint->getId()], Response::HTTP_SEE_OTHER);
            } catch (\DomainException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('webhook/index.html.twig', [
            'layout' => $this->webhookLayout(),
            'prefix' => $this->webhookRoutePrefix(),
            'endpoints' => $repository->findForOwner($all ? null : $owner),
            'show_owner' => $all,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function renderWebhookShow(WebhookEndpoint $endpoint, WebhookDeliveryRepository $deliveries): Response
    {
        return $this->render('webhook/show.html.twig', [
            'layout' => $this->webhookLayout(),
            'prefix' => $this->webhookRoutePrefix(),
            'endpoint' => $endpoint,
            'deliveries' => $deliveries->findLatestFor($endpoint),
        ]);
    }

    /**
     * @param \Closure(): string $action returns the success message
     */
    private function applyWebhookAction(Request $request, WebhookEndpoint $endpoint, \Closure $action): Response
    {
        if (!$this->isCsrfTokenValid(self::WEBHOOK_TOKEN, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $this->addFlash('success', $action());

        return $this->redirectToRoute($this->webhookRoutePrefix().'_show', ['id' => $endpoint->getId()], Response::HTTP_SEE_OTHER);
    }

    private function pingWebhook(Request $request, WebhookEndpoint $endpoint, WebhookPublisher $publisher): Response
    {
        return $this->applyWebhookAction($request, $endpoint, static function () use ($endpoint, $publisher): string {
            $publisher->ping($endpoint);

            return 'Événement de test envoyé : le résultat apparaît dans l\'historique.';
        });
    }

    private function enableWebhook(Request $request, WebhookEndpoint $endpoint, WebhookEndpoints $endpoints): Response
    {
        return $this->applyWebhookAction($request, $endpoint, static function () use ($endpoint, $endpoints): string {
            $endpoints->enable($endpoint);

            return 'Webhook réactivé.';
        });
    }

    private function redeliverWebhook(Request $request, WebhookEndpoint $endpoint, WebhookDelivery $delivery, WebhookPublisher $publisher): Response
    {
        if ($delivery->getEndpoint() !== $endpoint) {
            throw $this->createNotFoundException();
        }

        return $this->applyWebhookAction($request, $endpoint, static function () use ($delivery, $publisher): string {
            $publisher->redeliver($delivery);

            return \sprintf('Événement %s renvoyé.', $delivery->getEventId());
        });
    }

    private function deleteWebhook(Request $request, WebhookEndpoint $endpoint, WebhookEndpoints $endpoints): Response
    {
        if (!$this->isCsrfTokenValid(self::WEBHOOK_TOKEN, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $endpoints->remove($endpoint);
        $this->addFlash('success', 'Webhook supprimé.');

        return $this->redirectToRoute($this->webhookRoutePrefix().'_index', status: Response::HTTP_SEE_OTHER);
    }
}

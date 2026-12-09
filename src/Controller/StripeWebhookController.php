<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\OnlinePayment\OnlinePaymentFailed;
use App\Billing\OnlinePayment\OnlinePayments;
use App\Billing\OnlinePayment\PaymentGateway;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class StripeWebhookController
{
    public function __construct(
        private PaymentGateway $gateway,
        private OnlinePayments $payments,
    ) {
    }

    #[Route('/webhooks/stripe', name: 'webhook_stripe', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        try {
            $checkout = $this->gateway->completedCheckout($request->getContent(), (string) $request->headers->get('Stripe-Signature'));
        } catch (OnlinePaymentFailed $e) {
            return new Response($e->getMessage(), Response::HTTP_BAD_REQUEST);
        }

        if (null !== $checkout) {
            $this->payments->record($checkout);
        }

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}

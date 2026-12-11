<?php

declare(strict_types=1);

namespace App\Controller;

use App\Billing\OnlinePayment\CheckoutPurpose;
use App\Billing\OnlinePayment\OnlinePaymentFailed;
use App\Billing\OnlinePayment\OnlinePayments;
use App\Billing\OnlinePayment\PaymentGateway;
use App\Tipping\Tips;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class StripeWebhookController
{
    public function __construct(
        private PaymentGateway $gateway,
        private OnlinePayments $payments,
        private Tips $tips,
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

        match ($checkout?->purpose) {
            CheckoutPurpose::Invoice => $this->payments->record($checkout),
            CheckoutPurpose::Tip => $this->tips->record($checkout),
            null => null,
        };

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}

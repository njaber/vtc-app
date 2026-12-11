<?php

declare(strict_types=1);

namespace App\Tipping;

use App\Billing\OnlinePayment\CheckoutPurpose;
use App\Billing\OnlinePayment\CompletedCheckout;
use App\Billing\OnlinePayment\PaymentGateway;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\Tip;
use App\Repository\RideRepository;
use App\Repository\TipRepository;
use App\Shared\Money;
use App\Tipping\Event\TipReceived;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

final readonly class Tips
{
    public const array SUGGESTED_EUROS = [2, 5, 10];

    public function __construct(
        private PaymentGateway $gateway,
        private TipRepository $tips,
        private RideRepository $rides,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
        #[Autowire(env: 'int:APP_TIP_MAX')]
        private int $maxEuros,
    ) {
    }

    #[AsTwigFunction('can_tip')]
    public function canTip(Ride $ride): bool
    {
        return $this->gateway->isEnabled()
            && RideStatus::Completed === $ride->getStatus()
            && null !== $ride->getDriver()
            && null === $this->tips->findForRide($ride);
    }

    #[AsTwigFunction('tip_max')]
    public function maxEuros(): int
    {
        return $this->maxEuros;
    }

    public function checkoutUrl(Ride $ride, int $euros, string $successUrl, string $cancelUrl): string
    {
        if (!$this->canTip($ride)) {
            throw new InvalidTip('Un pourboire ne peut plus être laissé pour cette course.');
        }
        if ($euros < 1 || $euros > $this->maxEuros) {
            throw new InvalidTip(\sprintf('Le pourboire doit être compris entre 1 € et %d €.', $this->maxEuros));
        }

        return $this->gateway->tipCheckoutUrl($ride, Money::fromCents($euros * 100), $successUrl, $cancelUrl);
    }

    public function record(CompletedCheckout $checkout): bool
    {
        if (CheckoutPurpose::Tip !== $checkout->purpose) {
            throw new \InvalidArgumentException('Ce paiement n\'est pas un pourboire.');
        }
        if (null !== $this->tips->findOneBy(['reference' => $checkout->reference])) {
            return false;
        }

        $ride = $this->rides->find($checkout->subjectId);
        if (null === $ride || null !== $this->tips->findForRide($ride)) {
            $this->logger->critical('Pourboire {reference} refusé (course {ride} inconnue ou déjà gratifiée). Remboursement à prévoir.', ['reference' => $checkout->reference, 'ride' => $checkout->subjectId]);

            return false;
        }

        try {
            $tip = new Tip($ride, Money::fromCents($checkout->amountCents), $checkout->reference, $checkout->paidAt);
        } catch (\DomainException $e) {
            $this->logger->critical('Pourboire {reference} refusé : {reason}. Remboursement à prévoir.', ['reference' => $checkout->reference, 'reason' => $e->getMessage()]);

            return false;
        }

        $this->entityManager->persist($tip);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new TipReceived($tip));

        return true;
    }
}

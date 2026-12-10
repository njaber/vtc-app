<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\RecurringRides;
use App\Entity\RideSeries;
use Symfony\Component\HttpFoundation\Request;

trait AppliesSeriesActions
{
    private function applySeriesAction(RecurringRides $recurringRides, Request $request, RideSeries $series, string $action): void
    {
        if (!$this->isCsrfTokenValid('ride-series', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        try {
            $message = match ($action) {
                'suspendre' => \sprintf('Trajet régulier suspendu, %d course(s) à venir annulée(s).', $recurringRides->suspend($series)),
                'reprendre' => \sprintf('Trajet régulier repris, %d course(s) réservée(s).', $recurringRides->resume($series)),
                default => \sprintf('Trajet régulier terminé, %d course(s) à venir annulée(s).', $recurringRides->end($series)),
            };
            $this->addFlash('success', $message);
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }
    }
}

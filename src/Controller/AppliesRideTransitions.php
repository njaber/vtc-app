<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\InvalidRideTransition;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

trait AppliesRideTransitions
{
    /**
     * @param array<string, mixed> $routeParameters
     */
    private function applyTransition(callable $transition, string $successMessage, string $route, array $routeParameters): Response
    {
        try {
            $transition();
            $this->addFlash('success', $successMessage);
        } catch (InvalidRideTransition $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute($route, $routeParameters, Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessValidRideToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('ride-action', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}

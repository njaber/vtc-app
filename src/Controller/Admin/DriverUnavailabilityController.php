<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\HandlesUnavailabilities;
use App\Dispatch\Unavailabilities;
use App\Entity\Driver;
use App\Entity\DriverUnavailability;
use App\Repository\DriverUnavailabilityRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/chauffeurs')]
final class DriverUnavailabilityController extends AbstractController
{
    use HandlesUnavailabilities;

    #[Route('/{id}/indisponibilites', name: 'driver_unavailability_index', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function index(Request $request, Driver $driver, Unavailabilities $unavailabilities, DriverUnavailabilityRepository $repository, ClockInterface $clock): Response
    {
        $form = $this->handleUnavailabilityForm($request, $driver, $unavailabilities, $clock);
        if (null === $form) {
            return $this->redirectToRoute('driver_unavailability_index', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/driver/unavailabilities.html.twig', [
            'driver' => $driver,
            'unavailabilities' => $repository->findCurrentAndUpcoming($driver, $clock->now()),
            'form' => $form,
        ]);
    }

    #[Route('/indisponibilites/{id}/supprimer', name: 'driver_unavailability_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function delete(Request $request, DriverUnavailability $unavailability, Unavailabilities $unavailabilities): Response
    {
        if (!$this->isCsrfTokenValid('delete', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $driver = $unavailability->getDriver();
        $unavailabilities->remove($unavailability);
        $this->addFlash('success', 'Indisponibilité supprimée.');

        return $this->redirectToRoute('driver_unavailability_index', ['id' => $driver->getId()], Response::HTTP_SEE_OTHER);
    }
}

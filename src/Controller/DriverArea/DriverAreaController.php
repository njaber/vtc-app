<?php

declare(strict_types=1);

namespace App\Controller\DriverArea;

use App\Booking\RideWorkflow;
use App\Controller\AppliesRideTransitions;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\User;
use App\Repository\RideRepository;
use App\Security\RideVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/chauffeur')]
final class DriverAreaController extends AbstractController
{
    use AppliesRideTransitions;

    public function __construct(
        private readonly RideWorkflow $workflow,
    ) {
    }

    #[Route('', name: 'driver_area_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, RideRepository $rides): Response
    {
        $driver = $this->driverOf($user);
        $active = [];
        $history = [];

        foreach ($rides->findForDriver($driver) as $ride) {
            if ($ride->getStatus()->isFinal()) {
                $history[] = $ride;
            } else {
                $active[] = $ride;
            }
        }

        return $this->render('driver_area/index.html.twig', [
            'driver' => $driver,
            'active' => array_reverse($active),
            'history' => $history,
        ]);
    }

    #[Route('/courses/{id}', name: 'driver_area_ride_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    #[IsGranted(RideVoter::DRIVE, 'ride')]
    public function show(Ride $ride): Response
    {
        return $this->render('driver_area/ride_show.html.twig', ['ride' => $ride]);
    }

    #[Route('/courses/{id}/demarrer', name: 'driver_area_ride_start', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::DRIVE, 'ride')]
    public function start(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        return $this->applyTransition(fn () => $this->workflow->start($ride), 'Course démarrée. Bonne route !', 'driver_area_ride_show', ['id' => $ride->getId()]);
    }

    #[Route('/courses/{id}/terminer', name: 'driver_area_ride_complete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    #[IsGranted(RideVoter::DRIVE, 'ride')]
    public function complete(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        return $this->applyTransition(fn () => $this->workflow->complete($ride), 'Course terminée, la facture a été envoyée au client.', 'driver_area_ride_show', ['id' => $ride->getId()]);
    }

    private function driverOf(User $user): Driver
    {
        return $user->getDriver() ?? throw $this->createAccessDeniedException('Aucun chauffeur associé à ce compte.');
    }
}

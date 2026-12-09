<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\InvalidRideTransition;
use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideWorkflow;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Form\AssignDriverType;
use App\Form\RideBookingType;
use App\Repository\CustomerRepository;
use App\Repository\RideRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/courses')]
final class RideController extends AbstractController
{
    public function __construct(
        private readonly RideWorkflow $workflow,
    ) {
    }

    #[Route('', name: 'ride_index', methods: ['GET'])]
    public function index(RideRepository $rides, #[MapQueryParameter] ?string $statut = null): Response
    {
        $status = RideStatus::tryFrom((string) $statut);

        return $this->render('ride/index.html.twig', [
            'rides' => $rides->findByStatus($status),
            'currentStatus' => $status,
            'statuses' => RideStatus::cases(),
        ]);
    }

    #[Route('/nouvelle', name: 'ride_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        RideBooker $booker,
        CustomerRepository $customers,
        ClockInterface $clock,
        #[MapQueryParameter] ?int $client = null,
    ): Response {
        $booking = new RideBooking();
        $booking->customer = null !== $client ? $customers->find($client) : null;
        $inTwoHours = $clock->now()->modify('+2 hours');
        $booking->pickupAt = $inTwoHours->setTime((int) $inTwoHours->format('H'), 0);

        $form = $this->createForm(RideBookingType::class, $booking)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ride = $booker->book($booking);
            $this->addFlash('success', \sprintf('Course %s réservée : %s.', $ride->getReference(), $ride->getPrice()->format()));

            return $this->redirectToRoute('ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('ride/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'ride_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Ride $ride): Response
    {
        return $this->render('ride/show.html.twig', [
            'ride' => $ride,
            'assignForm' => $this->createAssignForm($ride),
        ]);
    }

    #[Route('/{id}/affecter', name: 'ride_assign', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function assign(Request $request, Ride $ride): Response
    {
        $form = $this->createAssignForm($ride)->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('ride/show.html.twig', ['ride' => $ride, 'assignForm' => $form]);
        }

        /** @var Driver $driver */
        $driver = $form->get('driver')->getData();

        return $this->apply($ride, fn () => $this->workflow->assign($ride, $driver), \sprintf('Course affectée à %s.', $driver->getFullName()));
    }

    #[Route('/{id}/demarrer', name: 'ride_start', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function start(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidToken($request);

        return $this->apply($ride, fn () => $this->workflow->start($ride), 'Course démarrée.');
    }

    #[Route('/{id}/terminer', name: 'ride_complete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function complete(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidToken($request);

        return $this->apply($ride, fn () => $this->workflow->complete($ride), 'Course terminée, facture émise.');
    }

    #[Route('/{id}/annuler', name: 'ride_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function cancel(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidToken($request);

        return $this->apply($ride, fn () => $this->workflow->cancel($ride), 'Course annulée.');
    }

    private function apply(Ride $ride, callable $transition, string $successMessage): Response
    {
        try {
            $transition();
            $this->addFlash('success', $successMessage);
        } catch (InvalidRideTransition $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
    }

    private function createAssignForm(Ride $ride): FormInterface
    {
        return $this->createForm(AssignDriverType::class, ['driver' => $ride->getDriver()], [
            'action' => $this->generateUrl('ride_assign', ['id' => $ride->getId()]),
        ]);
    }

    private function denyUnlessValidToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('ride-action', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}

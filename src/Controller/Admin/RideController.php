<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideWorkflow;
use App\Controller\AppliesRideTransitions;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Form\AssignDriverType;
use App\Form\RideBookingType;
use App\Promotion\InvalidPromoCode;
use App\Repository\CustomerRepository;
use App\Repository\RideRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/courses')]
final class RideController extends AbstractController
{
    use AppliesRideTransitions;

    public function __construct(
        private readonly RideWorkflow $workflow,
    ) {
    }

    #[Route('', name: 'ride_index', methods: ['GET'])]
    public function index(RideRepository $rides, #[MapQueryParameter] ?string $statut = null): Response
    {
        $status = RideStatus::tryFrom((string) $statut);

        return $this->render('admin/ride/index.html.twig', [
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
        #[MapQueryParameter]
        ?int $client = null,
    ): Response {
        $booking = new RideBooking();
        $booking->customer = null !== $client ? $customers->find($client) : null;
        $inTwoHours = $clock->now()->modify('+2 hours');
        $booking->pickupAt = $inTwoHours->setTime((int) $inTwoHours->format('H'), 0);

        $form = $this->createForm(RideBookingType::class, $booking)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $ride = $booker->book($booking);
            } catch (InvalidPromoCode $e) {
                $form->get('promoCode')->addError(new FormError($e->getMessage()));

                return $this->render('admin/ride/new.html.twig', ['form' => $form]);
            }
            $this->addFlash('success', \sprintf('Course %s réservée : %s.', $ride->getReference(), $ride->getPrice()->format()));

            return $this->redirectToRoute('ride_show', ['id' => $ride->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/ride/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'ride_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Ride $ride): Response
    {
        return $this->render('admin/ride/show.html.twig', [
            'ride' => $ride,
            'assignForm' => $this->createAssignForm($ride),
        ]);
    }

    #[Route('/{id}/affecter', name: 'ride_assign', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function assign(Request $request, Ride $ride): Response
    {
        $form = $this->createAssignForm($ride)->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('admin/ride/show.html.twig', ['ride' => $ride, 'assignForm' => $form]);
        }

        /** @var Driver $driver */
        $driver = $form->get('driver')->getData();

        return $this->applyTransition(fn () => $this->workflow->assign($ride, $driver), \sprintf('Course affectée à %s.', $driver->getFullName()), 'ride_show', ['id' => $ride->getId()]);
    }

    #[Route('/{id}/affecter/{driver}', name: 'ride_assign_suggested', requirements: ['id' => Requirement::DIGITS, 'driver' => Requirement::DIGITS], methods: ['POST'])]
    public function assignSuggested(Request $request, Ride $ride, #[MapEntity(id: 'driver')] Driver $driver): Response
    {
        $this->denyUnlessValidRideToken($request);
        $redirect = 'planning' === $request->getPayload()->getString('from') ? 'planning_index' : 'ride_show';

        return $this->applyTransition(
            fn () => $this->workflow->assign($ride, $driver),
            \sprintf('Course %s affectée à %s.', $ride->getReference(), $driver->getFullName()),
            $redirect,
            'ride_show' === $redirect ? ['id' => $ride->getId()] : [],
        );
    }

    #[Route('/{id}/demarrer', name: 'ride_start', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function start(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        return $this->applyTransition(fn () => $this->workflow->start($ride), 'Course démarrée.', 'ride_show', ['id' => $ride->getId()]);
    }

    #[Route('/{id}/terminer', name: 'ride_complete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function complete(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        return $this->applyTransition(fn () => $this->workflow->complete($ride, $request->getPayload()->getInt('waiting_minutes')), 'Course terminée, facture émise.', 'ride_show', ['id' => $ride->getId()]);
    }

    #[Route('/{id}/annuler', name: 'ride_cancel', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function cancel(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        $chargeFee = $request->getPayload()->getBoolean('frais');

        return $this->applyTransition(fn () => $this->workflow->cancel($ride, $chargeFee), $chargeFee ? 'Course annulée, frais d\'annulation facturés.' : 'Course annulée.', 'ride_show', ['id' => $ride->getId()]);
    }

    #[Route('/{id}/client-absent', name: 'ride_no_show', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function noShow(Request $request, Ride $ride): Response
    {
        $this->denyUnlessValidRideToken($request);

        return $this->applyTransition(fn () => $this->workflow->markNoShow($ride), 'Client déclaré absent, frais facturés.', 'ride_show', ['id' => $ride->getId()]);
    }

    /**
     * @return FormInterface<array{driver: ?Driver}>
     */
    private function createAssignForm(Ride $ride): FormInterface
    {
        return $this->createForm(AssignDriverType::class, ['driver' => $ride->getDriver()], [
            'action' => $this->generateUrl('ride_assign', ['id' => $ride->getId()]),
            'category' => $ride->getVehicleCategory(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Controller\Account;

use App\Booking\RecurringRides;
use App\Booking\RideSeriesRequest;
use App\Controller\AppliesSeriesActions;
use App\Entity\Customer;
use App\Entity\RideSeries;
use App\Entity\User;
use App\Form\RideSeriesType;
use App\Repository\RideSeriesRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/mon-compte/trajets-reguliers')]
final class RideSeriesController extends AbstractController
{
    use AppliesSeriesActions;

    public function __construct(
        private readonly RecurringRides $recurringRides,
    ) {
    }

    #[Route('', name: 'account_series_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, RideSeriesRepository $series): Response
    {
        return $this->render('account/series/index.html.twig', ['series' => $series->findForCustomer($this->customerOf($user))]);
    }

    #[Route('/nouveau', name: 'account_series_new', methods: ['GET', 'POST'])]
    public function new(#[CurrentUser] User $user, Request $request, ClockInterface $clock): Response
    {
        if (!$user->isEmailVerified()) {
            $this->addFlash('error', 'Confirmez d\'abord votre adresse e-mail pour réserver.');

            return $this->redirectToRoute('account_index', status: Response::HTTP_SEE_OTHER);
        }

        $seriesRequest = new RideSeriesRequest();
        $seriesRequest->startsOn = $clock->now()->modify('tomorrow');
        $seriesRequest->time = $clock->now()->setTime(8, 0);
        $form = $this->createForm(RideSeriesType::class, $seriesRequest)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $series = $this->recurringRides->create($this->customerOf($user), $seriesRequest);
            $this->addFlash('success', \sprintf('Trajet régulier enregistré (%s). Les courses sont réservées %d jours à l\'avance.', $series->describeSchedule(), RecurringRides::HORIZON_DAYS));

            return $this->redirectToRoute('account_series_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('account/series/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/{action}', name: 'account_series_action', requirements: ['id' => Requirement::DIGITS, 'action' => 'suspendre|reprendre|terminer'], methods: ['POST'])]
    public function action(#[CurrentUser] User $user, Request $request, RideSeries $series, string $action): Response
    {
        if ($series->getCustomer() !== $this->customerOf($user)) {
            throw $this->createNotFoundException('Trajet régulier introuvable.');
        }

        $this->applySeriesAction($this->recurringRides, $request, $series, $action);

        return $this->redirectToRoute('account_series_index', status: Response::HTTP_SEE_OTHER);
    }

    private function customerOf(User $user): Customer
    {
        return $user->getCustomer() ?? throw $this->createAccessDeniedException('Aucun dossier client associé à ce compte.');
    }
}

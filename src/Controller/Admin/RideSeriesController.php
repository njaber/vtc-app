<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Booking\RecurringRides;
use App\Controller\AppliesSeriesActions;
use App\Entity\RideSeries;
use App\Repository\RideSeriesRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[Route('/admin/trajets-reguliers')]
final class RideSeriesController extends AbstractController
{
    use AppliesSeriesActions;

    #[Route('', name: 'ride_series_index', methods: ['GET'])]
    public function index(RideSeriesRepository $series): Response
    {
        return $this->render('admin/ride_series/index.html.twig', ['series' => $series->findAllWithCustomers()]);
    }

    #[Route('/{id}/{action}', name: 'ride_series_action', requirements: ['id' => Requirement::DIGITS, 'action' => 'suspendre|reprendre|terminer'], methods: ['POST'])]
    public function action(Request $request, RideSeries $series, string $action, RecurringRides $recurringRides): Response
    {
        $this->applySeriesAction($recurringRides, $request, $series, $action);

        return $this->redirectToRoute('ride_series_index', status: Response::HTTP_SEE_OTHER);
    }
}

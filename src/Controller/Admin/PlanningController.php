<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Planning\WeekPlanning;
use App\Repository\DriverRepository;
use App\Repository\DriverUnavailabilityRepository;
use App\Repository\RideRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final class PlanningController extends AbstractController
{
    #[Route('/admin/planning', name: 'planning_index', methods: ['GET'])]
    public function __invoke(
        RideRepository $rides,
        DriverRepository $drivers,
        DriverUnavailabilityRepository $unavailabilities,
        ClockInterface $clock,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_REGEXP, options: ['regexp' => '/^\d{4}-W(0[1-9]|[1-4]\d|5[0-3])$/'])]
        ?string $semaine = null,
    ): Response {
        $today = $clock->now();
        $day = null === $semaine
            ? $today
            : $today->setISODate((int) substr($semaine, 0, 4), (int) substr($semaine, 6, 2));

        $monday = WeekPlanning::mondayOf($day);
        $allDrivers = $drivers->findAllOrdered();
        $planning = WeekPlanning::build(
            $monday,
            $allDrivers,
            $rides->findScheduledBetween($monday, $monday->modify('+7 days')),
            $unavailabilities->findForDriversBetween($allDrivers, $monday, $monday->modify('+7 days')),
        );

        return $this->render('admin/planning/index.html.twig', [
            'planning' => $planning,
            'today' => $today->format('Y-m-d'),
            'currentWeek' => $today->format('o-\WW'),
        ]);
    }
}

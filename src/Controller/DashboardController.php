<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\CustomerRepository;
use App\Repository\DriverRepository;
use App\Repository\InvoiceRepository;
use App\Repository\RideRepository;
use App\Shared\Money;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function __invoke(
        RideRepository $rides,
        CustomerRepository $customers,
        DriverRepository $drivers,
        InvoiceRepository $invoices,
        ClockInterface $clock,
    ): Response {
        $now = $clock->now();
        $monthStart = $now->modify('first day of this month midnight');

        return $this->render('dashboard/index.html.twig', [
            'counts' => $rides->countByStatus(),
            'upcoming' => $rides->findUpcoming($now, 8),
            'customerCount' => $customers->count(),
            'activeDriverCount' => $drivers->count(['active' => true]),
            'monthRevenue' => Money::fromCents($invoices->revenueCentsBetween($monthStart, $monthStart->modify('+1 month'))),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\RideStatus;
use App\Reporting\MonthlyRevenue;
use App\Reporting\Statistics;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

final class StatisticsController extends AbstractController
{
    private const array MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    #[Route('/admin/statistiques', name: 'statistics_index', methods: ['GET'])]
    public function __invoke(Statistics $statistics, ChartBuilderInterface $charts): Response
    {
        $revenue = $statistics->monthlyRevenue();
        $byStatus = $statistics->ridesByStatus();

        return $this->render('admin/statistics/index.html.twig', [
            'months' => Statistics::MONTHS,
            'revenue' => $revenue,
            'totalInvoiced' => array_sum(array_map(static fn (MonthlyRevenue $m) => $m->invoiced->cents, $revenue)),
            'totalCollected' => array_sum(array_map(static fn (MonthlyRevenue $m) => $m->collected->cents, $revenue)),
            'drivers' => $statistics->driverPerformance(),
            'revenueChart' => $this->revenueChart($charts, $revenue),
            'statusChart' => $this->statusChart($charts, $byStatus),
        ]);
    }

    /**
     * @param list<MonthlyRevenue> $revenue
     */
    private function revenueChart(ChartBuilderInterface $charts, array $revenue): Chart
    {
        $chart = $charts->createChart(Chart::TYPE_BAR);
        $chart->setData([
            'labels' => array_map(static fn (MonthlyRevenue $m) => self::MONTHS[(int) $m->month->format('n') - 1].' '.$m->month->format('y'), $revenue),
            'datasets' => [
                [
                    'label' => 'Facturé TTC (€)',
                    'backgroundColor' => '#facc15',
                    'borderRadius' => 4,
                    'data' => array_map(static fn (MonthlyRevenue $m) => $m->invoiced->cents / 100, $revenue),
                ],
                [
                    'label' => 'Encaissé (€)',
                    'backgroundColor' => '#111827',
                    'borderRadius' => 4,
                    'data' => array_map(static fn (MonthlyRevenue $m) => $m->collected->cents / 100, $revenue),
                ],
            ],
        ]);
        $chart->setOptions([
            'maintainAspectRatio' => false,
            'scales' => ['y' => ['beginAtZero' => true]],
            'plugins' => ['legend' => ['position' => 'bottom']],
        ]);

        return $chart;
    }

    /**
     * @param array<string, int> $byStatus
     */
    private function statusChart(ChartBuilderInterface $charts, array $byStatus): Chart
    {
        $colors = [
            RideStatus::Booked->value => '#f59e0b',
            RideStatus::Assigned->value => '#3b82f6',
            RideStatus::InProgress->value => '#8b5cf6',
            RideStatus::Completed->value => '#22c55e',
            RideStatus::Cancelled->value => '#9ca3af',
            RideStatus::NoShow->value => '#ef4444',
        ];

        $chart = $charts->createChart(Chart::TYPE_DOUGHNUT);
        $chart->setData([
            'labels' => array_map(static fn (RideStatus $s) => $s->label(), RideStatus::cases()),
            'datasets' => [[
                'data' => array_map(static fn (RideStatus $s) => $byStatus[$s->value] ?? 0, RideStatus::cases()),
                'backgroundColor' => array_map(static fn (RideStatus $s) => $colors[$s->value], RideStatus::cases()),
            ]],
        ]);
        $chart->setOptions([
            'maintainAspectRatio' => false,
            'plugins' => ['legend' => ['position' => 'bottom']],
        ]);

        return $chart;
    }
}

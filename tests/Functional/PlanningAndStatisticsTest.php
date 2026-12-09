<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;

final class PlanningAndStatisticsTest extends AppWebTestCase
{
    public function testPlanningShowsTheWeekRides(): void
    {
        $monday = new \DateTimeImmutable('monday next week');
        $customer = $this->createCustomer();
        $assigned = $this->bookRide($customer, $monday->format('Y-m-d 09:00'));
        $this->workflow()->assign($assigned, $this->createDriver());
        $this->bookRide($customer, $monday->modify('+1 day')->format('Y-m-d 14:30'));
        $this->logIn();

        $this->client->request('GET', '/admin/planning?semaine='.$monday->format('o-\WW'));

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.slot');
        self::assertSelectorTextContains('.planning__unassigned', '14:30');
        self::assertSelectorTextContains('.slot--assigned', $assigned->getReference());
    }

    public function testInvalidWeekIsNotFound(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/planning?semaine=2026-W60');

        self::assertResponseStatusCodeSame(404);
    }

    public function testStatisticsShowCompletedRides(): void
    {
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $workflow = $this->workflow();
        $workflow->assign($ride, $this->createDriver());
        $workflow->start($ride);
        $workflow->complete($ride);
        $this->logIn();

        $this->client->request('GET', '/admin/statistiques');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.table', 'Nicolas');
        self::assertSelectorTextContains('.stats', $ride->getPrice()->format());
        self::assertSelectorCount(2, '[data-controller="symfony--ux-chartjs--chart"]');
    }

    public function testDriversCannotSeeAdminPages(): void
    {
        $this->logIn(User::forDriver($this->createDriver()));

        $this->client->request('GET', '/admin/statistiques');

        self::assertResponseStatusCodeSame(403);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Billing\CreditNoteIssuer;
use App\Entity\Driver;
use App\Entity\DriverStatement;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\User;
use App\Payroll\DriverStatements;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

final class DriverStatementTest extends AppWebTestCase
{
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testMonthlyStatementLeavesOutCancelledInvoicesAndIsIssuedOnce(): void
    {
        $driver = $this->createDriver();
        $other = $this->createDriver('ZZ-999-ZZ');

        Clock::set(new MockClock('first day of last month 10:00'));
        $kept = $this->completedRide($driver, 'first day of last month 11:00');
        $refunded = $this->completedRide($driver, 'first day of last month 15:00');
        $this->completedRide($other, 'first day of last month 18:00');
        Clock::set(new MockClock('first day of last month +3 days 10:00'));
        static::getContainer()->get(CreditNoteIssuer::class)->cancel($this->findOne(Invoice::class, ['id' => $refunded->getInvoice()?->getId()]), 'Course offerte.');
        Clock::set(new NativeClock());
        $thisMonth = $this->completedRide($driver, '+1 hour');

        $payroll = static::getContainer()->get(DriverStatements::class);
        $statements = $payroll->issueForMonth($payroll->previousMonth());
        self::assertCount(2, $statements);
        self::assertSame([], $payroll->issueForMonth($payroll->previousMonth()));

        $statement = $this->findOne(DriverStatement::class, ['driver' => $driver]);
        self::assertSame([$kept->getReference()], array_column($statement->getLines(), 'reference'));
        $net = $kept->getPrice()->excludingVat(10);
        self::assertSame($net->cents - (int) round($net->cents * 20 / 100), $statement->getEarnings()->cents);
        self::assertSame(1, $payroll->earnings($driver, new \DateTimeImmutable())->rideCount());
        self::assertSame($thisMonth->getReference(), $payroll->earnings($driver, new \DateTimeImmutable())->lines[0]->reference);

        $this->expectException(\DomainException::class);
        $payroll->issueForMonth(new \DateTimeImmutable());
    }

    public function testAdminIssuesStatementsAndDriversSeeOnlyTheirOwn(): void
    {
        $driver = $this->createDriver();
        $other = $this->createDriver('ZZ-999-ZZ');
        Clock::set(new MockClock('first day of last month 10:00'));
        $this->completedRide($driver, 'first day of last month 11:00');
        $this->completedRide($other, 'first day of last month 14:00');
        Clock::set(new NativeClock());

        $this->logIn();
        $this->client->request('GET', '/admin/releves');
        $this->client->submitForm('Émettre les relevés de '.new \DateTimeImmutable('first day of last month')->format('m/Y'));
        self::assertResponseRedirects('/admin/releves', 303);
        self::assertEmailCount(2);
        $email = self::sentEmail();
        self::assertEmailAttachmentCount($email, 1);
        self::assertStringStartsWith('Votre relevé de ', (string) $email->getSubject());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', '2 relevé(s)');

        $mine = $this->findOne(DriverStatement::class, ['driver' => $driver]);
        $theirs = $this->findOne(DriverStatement::class, ['driver' => $other]);

        $this->client->request('GET', '/admin/releves/'.$mine->getId().'.pdf');
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');

        $this->client->request('GET', '/admin/exports/releves-chauffeurs.csv?du='.new \DateTimeImmutable('first day of last month')->format('Y-m-d').'&au='.new \DateTimeImmutable('last day of last month')->format('Y-m-d'));
        $csv = (string) $this->client->getInternalResponse()->getContent();
        self::assertStringContainsString($mine->getNumber(), $csv);
        self::assertStringContainsString('20 %', $csv);

        $this->logIn(User::forDriver($this->findOne(Driver::class, ['id' => $driver->getId()])));
        $this->client->request('GET', '/chauffeur/releves');
        self::assertSelectorTextContains('main', $mine->getNumber());
        self::assertSelectorTextNotContains('main', $theirs->getNumber());
        $this->client->request('GET', '/chauffeur/releves/'.$mine->getId().'.pdf');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/chauffeur/releves/'.$theirs->getId().'.pdf');
        self::assertResponseStatusCodeSame(404);
    }

    private function completedRide(Driver $driver, string $pickupAt): Ride
    {
        $ride = $this->bookRide($this->createCustomer(uniqid('client', true).'@example.com'), $pickupAt);
        $this->workflow()->assign($ride, $driver);
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);

        return $ride;
    }
}

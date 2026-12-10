<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\BusinessAccount;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class BusinessInvoiceTest extends TestCase
{
    public function testGroupsRidesOfTheAccountWithADueDate(): void
    {
        $account = self::account();
        $first = self::memberRide($account, 2200);
        $second = self::memberRide($account, 4800);

        $invoice = Invoice::forBusinessAccount('F-2027-00001', $account, [$first, $second], 'décembre 2026', 10, new \DateTimeImmutable('2027-01-01 06:00'));

        self::assertSame(7000, $invoice->getTotalIncludingTax()->cents);
        self::assertCount(2, $invoice->getLines());
        self::assertSame(4800, $invoice->getLines()[1]['amount']->cents);
        self::assertSame('Courses de décembre 2026 (2 courses)', $invoice->getDescription());
        self::assertSame('Acme', $invoice->getBilledName());
        self::assertSame('compta@acme.example', $invoice->getBilledEmail());
        self::assertSame("1 rue de la Paix\n75002 Paris", $invoice->getBilledAddress());
        self::assertNull($invoice->getCustomer());
        self::assertSame('2027-01-31', $invoice->getDueAt()->format('Y-m-d'));
        self::assertFalse($invoice->isDueOnReceipt());
        self::assertSame($invoice, $first->getInvoice());
        self::assertSame($invoice, $second->getInvoice());
    }

    public function testRemindersStartAfterTheDueDate(): void
    {
        $account = self::account();
        $invoice = Invoice::forBusinessAccount('F-2027-00001', $account, [self::memberRide($account)], 'décembre 2026', 10, new \DateTimeImmutable('2027-01-01'));

        self::assertFalse($invoice->isDueForReminder(new \DateTimeImmutable('2027-02-10')));
        self::assertTrue($invoice->isDueForReminder(new \DateTimeImmutable('2027-02-16')));
    }

    public function testRideOfAnotherCustomerIsRefused(): void
    {
        $this->expectExceptionMessage("n'appartient pas au compte Acme");

        Invoice::forBusinessAccount('F-2027-00001', self::account(), [RideFactory::completedRide()], 'décembre 2026', 10, new \DateTimeImmutable('2027-01-01'));
    }

    public function testRideIsInvoicedOnlyOnce(): void
    {
        $account = self::account();
        $ride = self::memberRide($account);
        Invoice::forBusinessAccount('F-2027-00001', $account, [$ride], 'décembre 2026', 10, new \DateTimeImmutable('2027-01-01'));

        $this->expectExceptionMessage('déjà facturée (F-2027-00001)');
        Invoice::forBusinessAccount('F-2027-00002', $account, [$ride], 'décembre 2026', 10, new \DateTimeImmutable('2027-01-01'));
    }

    public function testUnfinishedRideCannotBeInvoiced(): void
    {
        $account = self::account();
        $ride = RideFactory::ride();
        $ride->getCustomer()->setBusinessAccount($account);

        $this->expectExceptionMessage("n'est pas terminée");
        Invoice::forBusinessAccount('F-2027-00001', $account, [$ride], 'décembre 2026', 10, new \DateTimeImmutable('2027-01-01'));
    }

    public function testIndividualInvoiceIsDueOnReceipt(): void
    {
        $invoice = Invoice::forRide('F-2026-00001', RideFactory::completedRide(), 10, new \DateTimeImmutable('2026-12-24 10:00'));

        self::assertTrue($invoice->isDueOnReceipt());
        self::assertCount(1, $invoice->getLines());
        self::assertNotNull($invoice->getCustomer());
    }

    private static function account(): BusinessAccount
    {
        $account = new BusinessAccount();
        $account->setName('Acme');
        $account->setBillingEmail('Compta@Acme.example');
        $account->setBillingAddress("1 rue de la Paix\n75002 Paris");

        return $account;
    }

    private static function memberRide(BusinessAccount $account, int $priceCents = 2200): Ride
    {
        $ride = RideFactory::completedRide($priceCents);
        $ride->getCustomer()->setBusinessAccount($account);

        return $ride;
    }
}

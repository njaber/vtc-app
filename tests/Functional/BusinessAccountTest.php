<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Billing\MonthlyInvoicing;
use App\Entity\BusinessAccount;
use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\User;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

final class BusinessAccountTest extends AppWebTestCase
{
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testAdminCreatesAccountAttachesCustomerAndInvoicesNow(): void
    {
        $this->logIn();
        $this->client->request('GET', '/admin/entreprises/nouveau');
        $this->client->submitForm('Enregistrer', [
            'business_account[name]' => 'Acme',
            'business_account[billingEmail]' => 'compta@acme.example',
            'business_account[billingAddress]' => "1 rue de la Paix\n75002 Paris",
            'business_account[siret]' => '123 456 789 00012',
            'business_account[paymentTermDays]' => '45',
        ]);
        self::assertResponseRedirects(null, 303);
        $account = $this->findOne(BusinessAccount::class, ['name' => 'Acme']);

        $customer = $this->createCustomer();
        $this->client->request('GET', '/admin/clients/'.$customer->getId().'/modifier');
        $this->client->submitForm('Enregistrer', ['customer[businessAccount]' => (string) $account->getId()]);
        self::assertResponseRedirects(null, 303);
        $customer = $this->findOne(Customer::class, ['id' => $customer->getId()]);
        self::assertSame('Acme', $customer->getBusinessAccount()?->getName());

        $first = $this->completedRide($customer, 'AB-123-CD');
        $second = $this->completedRide($customer, 'GD-404-GH');
        self::assertSame(0, $this->entityManager()->getRepository(Invoice::class)->count());

        $this->client->request('GET', '/admin/entreprises/'.$account->getId());
        self::assertSelectorTextContains('main', $first->getReference());
        $this->client->submitForm('Facturer maintenant');
        self::assertResponseRedirects('/admin/entreprises/'.$account->getId(), 303);
        self::assertEmailCount(1);
        $email = self::sentEmail();
        self::assertEmailAddressContains($email, 'to', 'compta@acme.example');
        self::assertEmailAttachmentCount($email, 1);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Facture F-');
        self::assertSelectorTextContains('main', 'Aucune course terminée en attente');

        $invoice = $this->findOne(Invoice::class);
        self::assertCount(2, $invoice->getRides());
        self::assertSame($first->getPrice()->add($second->getPrice())->cents, $invoice->getTotalIncludingTax()->cents);
        self::assertSame($invoice->getIssuedAt()->modify('+45 days')->format('Y-m-d'), $invoice->getDueAt()->format('Y-m-d'));

        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        self::assertSelectorTextContains('main', $second->getReference());
        self::assertSelectorTextContains('main', 'Échéance le');

        $this->logIn(User::forCustomer($this->findOne(Customer::class, ['id' => $customer->getId()])));
        $this->client->request('GET', '/mon-compte');
        self::assertAnySelectorTextContains('td', '2 courses');
        $this->client->request('GET', '/mon-compte/factures/'.$invoice->getId());
        self::assertResponseIsSuccessful();
    }

    public function testInvoiceIsVisibleToColleaguesOnly(): void
    {
        $account = $this->createAccount();
        $colleague = $this->createCustomer('collegue@example.com');
        $colleague->setBusinessAccount($account);
        $outsider = $this->createCustomer('autre@example.com');
        $customer = $this->member($account);
        $this->completedRide($customer);
        $invoice = static::getContainer()->get(MonthlyInvoicing::class)->issueNow($account)[0];

        $this->logIn(User::forCustomer($colleague));
        $this->client->request('GET', '/mon-compte/factures/'.$invoice->getId());
        self::assertResponseIsSuccessful();

        $this->logIn(User::forCustomer($this->findOne(Customer::class, ['id' => $outsider->getId()])));
        $this->client->request('GET', '/mon-compte/factures/'.$invoice->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testMonthlyRunInvoicesPastMonthsOnly(): void
    {
        $account = $this->createAccount();
        $customer = $this->member($account);
        $individual = $this->createCustomer('particulier@example.com');

        Clock::set(new MockClock('first day of last month 10:00'));
        $lastMonth = $this->completedRide($customer, 'AB-123-CD');
        $individualRide = $this->completedRide($individual, 'XY-999-ZZ');
        Clock::set(new NativeClock());
        $thisMonth = $this->completedRide($customer, 'GD-404-GH');

        $invoicing = static::getContainer()->get(MonthlyInvoicing::class);
        $invoices = $invoicing->issueForPastMonths();
        self::assertCount(1, $invoices);
        self::assertSame([], $invoicing->issueForPastMonths());

        self::assertSame($account->getId(), $invoices[0]->getBusinessAccount()?->getId());
        self::assertStringStartsWith('Courses de ', $invoices[0]->getDescription());
        self::assertSame($invoices[0]->getId(), $this->findOne(Ride::class, ['id' => $lastMonth->getId()])->getInvoice()?->getId());
        self::assertNull($this->findOne(Ride::class, ['id' => $thisMonth->getId()])->getInvoice());
        self::assertNull($this->findOne(Ride::class, ['id' => $individualRide->getId()])->getInvoice()?->getBusinessAccount());
        self::assertNotNull($this->findOne(Ride::class, ['id' => $individualRide->getId()])->getInvoice());
    }

    private function createAccount(): BusinessAccount
    {
        $account = new BusinessAccount();
        $account->setName('Acme');
        $account->setBillingEmail('compta@acme.example');
        $account->setBillingAddress('1 rue de la Paix, 75002 Paris');
        $this->entityManager()->persist($account);
        $this->entityManager()->flush();

        return $account;
    }

    private function member(BusinessAccount $account): Customer
    {
        $customer = $this->createCustomer();
        $customer->setBusinessAccount($account);
        $this->entityManager()->flush();

        return $customer;
    }

    private function completedRide(Customer $customer, string $plate = 'AB-123-CD'): Ride
    {
        $ride = $this->bookRide($customer, '+1 hour');
        $this->workflow()->assign($ride, $this->createDriver($plate));
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);

        return $ride;
    }
}

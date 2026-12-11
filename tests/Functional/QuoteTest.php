<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Customer;
use App\Entity\Quote;
use App\Entity\QuoteStatus;
use App\Entity\Ride;
use App\Quoting\QuoteResponses;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

final class QuoteTest extends AppWebTestCase
{
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testProspectAcceptsTheQuoteFromTheEmailLink(): void
    {
        $link = $this->issueQuoteForProspect();

        $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Devis D-'.date('Y').'-00001');
        self::assertSelectorTextContains('.details', '1. Place de la Bastille, Paris');

        $this->client->submitForm('Accepter et réserver');
        self::assertResponseRedirects();
        self::assertEmailCount(1);
        self::assertEmailHeaderSame(self::sentEmail(), 'subject', 'Réservation confirmée — course C-000001');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Votre course C-000001');

        $quote = $this->findOne(Quote::class);
        $ride = $this->findOne(Ride::class);
        $customer = $this->findOne(Customer::class, ['email' => 'paul.durand@example.com']);
        self::assertSame(QuoteStatus::Accepted, $quote->getStatus());
        self::assertSame($ride, $quote->getRide());
        self::assertSame($customer, $ride->getCustomer());
        self::assertSame('Durand Transports', $customer->getCompany());
        self::assertSame(3460, $ride->getPrice()->cents);
        self::assertSame(['Place de la Bastille, Paris'], $ride->getStops());
        self::assertStringStartsWith('Devis D-', (string) $ride->getNotes());

        $this->client->request('GET', $link);
        self::assertSelectorNotExists('form[action*="accepter"]');
        self::assertSelectorTextContains('.card', 'Vous avez accepté ce devis');
    }

    public function testExistingCustomerIsReusedAndPriceIsTheQuotedOne(): void
    {
        $existing = $this->createCustomer('paul.durand@example.com');
        $link = $this->issueQuoteForProspect();

        $quote = $this->findOne(Quote::class);
        new \ReflectionProperty(Quote::class, 'priceCents')->setValue($quote, 9900);
        $this->entityManager()->flush();

        $this->client->request('GET', $link);
        $this->client->submitForm('Accepter et réserver');

        $ride = $this->findOne(Ride::class);
        self::assertSame($existing->getId(), $ride->getCustomer()->getId());
        self::assertSame(9900, $ride->getPrice()->cents, 'Le prix du devis est ferme, même si le tarif a changé.');
        self::assertSame(1, $this->entityManager()->getRepository(Customer::class)->count());
    }

    public function testTamperedLinkIsRejected(): void
    {
        $link = $this->issueQuoteForProspect();

        $this->client->request('GET', str_replace('_hash=', '_hash=x', $link));
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/devis/'.$this->findOne(Quote::class)->getId());
        self::assertResponseStatusCodeSame(404);
    }

    public function testProspectDeclines(): void
    {
        $link = $this->issueQuoteForProspect();

        $this->client->request('GET', $link);
        $this->client->submitForm('Refuser');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'Votre réponse a bien été enregistrée');
        self::assertSame(QuoteStatus::Declined, $this->findOne(Quote::class)->getStatus());
        self::assertSame(0, $this->entityManager()->getRepository(Ride::class)->count());
    }

    public function testWithdrawnQuoteCannotBeAccepted(): void
    {
        $link = $this->issueQuoteForProspect();
        $quote = $this->findOne(Quote::class);
        $this->client->request('GET', '/admin/devis/'.$quote->getId());
        $this->client->submitForm('Retirer le devis');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.badge', 'Retiré');

        $this->client->request('GET', $link);
        self::assertSelectorTextContains('.card', 'ne peut plus être accepté');
        self::assertSelectorNotExists('form[action*="accepter"]');
    }

    public function testDisplayLinkDoesNotSignTheAcceptAction(): void
    {
        $link = $this->issueQuoteForProspect();
        $id = $this->findOne(Quote::class)->getId();

        $this->client->request('POST', str_replace('/devis/'.$id.'?', '/devis/'.$id.'/accepter?', $link), ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->entityManager()->getRepository(Ride::class)->count());
    }

    public function testQuotesExpireWhenValidityIsOver(): void
    {
        $this->issueQuoteForProspect(validityDays: 1);
        Clock::set(new MockClock('+2 days'));

        self::assertSame(1, static::getContainer()->get(QuoteResponses::class)->expireDue());
        self::assertSame(QuoteStatus::Expired, $this->findOne(Quote::class)->getStatus());
    }

    public function testProspectDetailsAreRequiredWithoutCustomer(): void
    {
        $this->logIn();
        $this->client->request('GET', '/admin/devis/nouveau');
        $this->client->submitForm('Envoyer le devis', [
            'quote_request[pickupAddress]' => 'Gare de Lyon, Paris',
            'quote_request[dropoffAddress]' => 'Montreuil',
            'quote_request[distanceKm]' => '12',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Choisissez un client ou indiquez l\'e-mail du prospect.');
    }

    private function issueQuoteForProspect(int $validityDays = 15): string
    {
        $this->logIn();
        $this->client->request('POST', '/admin/devis/nouveau', ['quote_request' => [
            'customer' => '',
            'firstName' => 'Paul',
            'lastName' => 'Durand',
            'email' => 'Paul.Durand@example.com',
            'phone' => '06 00 00 00 00',
            'company' => 'Durand Transports',
            'pickupAddress' => 'Gare de Lyon, Paris',
            'stops' => ['Place de la Bastille, Paris'],
            'dropoffAddress' => 'Montreuil',
            'pickupAt' => new \DateTimeImmutable('+5 days 10:00')->format('Y-m-d\TH:i'),
            'distanceKm' => '12',
            'vehicleCategory' => 'standard',
            'passengers' => '1',
            'validityDays' => (string) $validityDays,
            '_token' => 'csrf-token',
        ]], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects();
        self::assertEmailCount(1);
        $email = self::sentEmail();
        self::assertEmailHeaderSame($email, 'subject', 'Votre devis D-'.date('Y').'-00001');
        self::assertEmailAttachmentCount($email, 1);

        return self::linkIn($email);
    }
}

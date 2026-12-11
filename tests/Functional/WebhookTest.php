<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Customer;
use App\Entity\User;
use App\Entity\WebhookDelivery;
use App\Entity\WebhookEndpoint;
use App\Entity\WebhookEventType;
use App\Webhook\WebhookEndpointData;
use App\Webhook\WebhookEndpoints;
use App\Webhook\WebhookSignature;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

final class WebhookTest extends AppWebTestCase
{
    public function testCustomerReceivesSignedEventsForOwnRidesOnly(): void
    {
        $customer = $this->createCustomer();
        $this->logIn(User::forCustomer($customer));

        $form = $this->client->request('GET', '/mon-compte/webhooks')->selectButton('Créer')->form([
            'webhook_endpoint[url]' => 'https://exemple.fr/hooks/vtc',
            'webhook_endpoint[description]' => 'ERP',
        ]);
        $checkboxes = $form['webhook_endpoint[events]'];
        self::assertIsArray($checkboxes);
        foreach ($checkboxes as $checkbox) {
            self::assertInstanceOf(ChoiceFormField::class, $checkbox);
            $values = $checkbox->availableOptionValues();
            if (\in_array('ride.booked', $values, true) || \in_array('ride.cancelled', $values, true)) {
                $checkbox->tick();
            }
        }
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        $secret = $this->client->getCrawler()->filter('.notice--token code')->text();
        self::assertStringStartsWith('whsec_', $secret);

        $customer = $this->findOne(Customer::class, ['email' => 'claire@example.com']);
        $ride = $this->bookRide($customer);
        $this->bookRide($this->createCustomer('autre@example.com'));
        $this->workflow()->assign($ride, $this->createDriver());

        $requests = WebhookReceiver::requests();
        self::assertCount(1, $requests);
        $request = $requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://exemple.fr/hooks/vtc', $request['url']);
        self::assertSame(
            WebhookSignature::sign($secret, $request['headers']['webhook-id'], (int) $request['headers']['webhook-timestamp'], $request['body']),
            $request['headers']['webhook-signature'],
        );

        $payload = json_decode($request['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame('ride.booked', $payload['type']);
        self::assertSame($request['headers']['webhook-id'], $payload['id']);
        $data = $payload['data'];
        self::assertIsArray($data);
        self::assertIsArray($data['ride']);
        self::assertSame('C-000001', $data['ride']['reference']);

        $delivery = $this->findOne(WebhookDelivery::class);
        self::assertSame('Livré', $delivery->getStatusLabel());
        self::assertSame(200, $delivery->getLastStatusCode());
    }

    public function testAdminEndpointGetsEverythingAndFailuresAreRetriedThenRedelivered(): void
    {
        $admin = $this->logIn();
        $endpoint = $this->createEndpoint($admin, [WebhookEventType::RideBooked, WebhookEventType::InvoiceIssued]);

        WebhookReceiver::respondWith(500, 502, 503, 500, 500);
        $this->bookRide($this->createCustomer());

        self::assertCount(5, WebhookReceiver::requests());
        $delivery = $this->findOne(WebhookDelivery::class);
        self::assertSame('Échec', $delivery->getStatusLabel());
        self::assertSame('Réponse HTTP 500', $delivery->getLastError());
        self::assertSame(1, $this->findOne(WebhookEndpoint::class)->getConsecutiveFailures());

        $this->client->request('GET', '/admin/webhooks/'.$endpoint->getId());
        $this->client->submitForm('Renvoyer');
        self::assertResponseRedirects('/admin/webhooks/'.$endpoint->getId(), 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.table', 'Livré');
        self::assertCount(6, WebhookReceiver::requests());
        self::assertSame(0, $this->findOne(WebhookEndpoint::class)->getConsecutiveFailures());
    }

    public function testPingAndDisabledEndpoint(): void
    {
        $admin = $this->logIn();
        $endpoint = $this->createEndpoint($admin, [WebhookEventType::RideCancelled]);

        $this->client->request('GET', '/admin/webhooks/'.$endpoint->getId());
        $this->client->submitForm('Envoyer un test');
        $this->client->followRedirect();
        $ping = json_decode(WebhookReceiver::requests()[0]['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($ping);
        self::assertSame('ping', $ping['type']);

        $endpoint = $this->findOne(WebhookEndpoint::class);
        for ($i = 0; $i < WebhookEndpoint::MAX_CONSECUTIVE_FAILURES; ++$i) {
            $endpoint->recordFailure(new \DateTimeImmutable());
        }
        $this->entityManager()->flush();

        $this->bookRide($this->createCustomer());
        self::assertCount(1, WebhookReceiver::requests());

        $this->client->request('GET', '/admin/webhooks/'.$endpoint->getId());
        self::assertSelectorTextContains('.badge--danger', 'Désactivé');
        $this->client->submitForm('Réactiver');
        self::assertTrue($this->findOne(WebhookEndpoint::class)->isActive());
    }

    public function testValidationAndOwnership(): void
    {
        $other = User::forCustomer($this->createCustomer('autre@example.com'));
        $this->entityManager()->persist($other);
        $this->entityManager()->flush();
        $foreign = $this->createEndpoint($other, [WebhookEventType::RideBooked]);

        $this->logIn(User::forCustomer($this->createCustomer()));
        $this->client->request('GET', '/mon-compte/webhooks');
        $this->client->submitForm('Créer', ['webhook_endpoint[url]' => 'http://exemple.fr/hook']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'https://');
        self::assertSelectorTextContains('form', 'au moins un événement');
        self::assertSelectorTextNotContains('.card', 'exemple.fr');

        $this->client->request('GET', '/mon-compte/webhooks/'.$foreign->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin/webhooks');
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @param list<WebhookEventType> $events
     */
    private function createEndpoint(User $owner, array $events): WebhookEndpoint
    {
        $data = new WebhookEndpointData();
        $data->url = 'https://partenaire.example.com/webhooks';
        $data->events = $events;

        return static::getContainer()->get(WebhookEndpoints::class)->create($owner, $data);
    }
}

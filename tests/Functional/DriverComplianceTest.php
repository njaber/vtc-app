<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Compliance\DriverDocuments;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Entity\DriverDocumentType;
use App\Entity\DriverUnavailability;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\User;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;

final class DriverComplianceTest extends AppWebTestCase
{
    protected function tearDown(): void
    {
        new Filesystem()->remove(static::getContainer()->getParameter('kernel.project_dir').'/var/documents/test');
        parent::tearDown();
    }

    public function testAdminRecordsADocumentWithItsProofAndTheDriverCanReadIt(): void
    {
        $driver = $this->createDriver();
        $this->logIn();
        $pdf = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents((string) $pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        $crawler = $this->client->request('GET', '/admin/chauffeurs/'.$driver->getId().'/documents');
        $form = $crawler->selectButton('Enregistrer')->form([
            'driver_document_data[type]' => DriverDocumentType::Insurance->value,
            'driver_document_data[expiresOn]' => '2031-03-31',
        ]);
        $file = $form['driver_document_data[file]'];
        self::assertInstanceOf(FileFormField::class, $file);
        $file->upload((string) $pdf);
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Assurance transport de personnes enregistré, valable jusqu\'au 31/03/2031');

        $document = $this->findOne(DriverDocument::class, ['type' => DriverDocumentType::Insurance]);
        self::assertSame(1, $this->entityManager()->getRepository(DriverDocument::class)->count(['type' => DriverDocumentType::Insurance]), 'Le document est renouvelé, pas dupliqué.');
        self::assertSame('application/pdf', $document->getFile()?->mimeType);

        $this->client->request('GET', '/admin/chauffeurs/documents/'.$document->getId().'/fichier');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');

        $this->logIn(User::forDriver($this->findOne(Driver::class)));
        $this->client->request('GET', '/chauffeur/documents');
        self::assertSelectorTextContains('table', '31/03/2031');
        $this->client->request('GET', '/chauffeur/documents/'.$document->getId().'/fichier');
        self::assertResponseIsSuccessful();
    }

    public function testDriverCannotDownloadSomeoneElsesDocument(): void
    {
        $other = $this->createDriver('ZZ-999-ZZ');
        $this->logIn(User::forDriver($this->createDriver()));
        $document = $other->getDocument(DriverDocumentType::DrivingLicence);

        $this->client->request('GET', '/chauffeur/documents/'.$document?->getId().'/fichier');

        self::assertResponseStatusCodeSame(404);
    }

    public function testExpiredDocumentBlocksAssignment(): void
    {
        $driver = $this->createDriver();
        $driver->getDocument(DriverDocumentType::VtcCard)?->renew(new \DateTimeImmutable('today'), null, new \DateTimeImmutable());
        $this->entityManager()->flush();
        $ride = $this->bookRide($this->createCustomer(), '+2 days');
        $this->logIn();

        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        self::assertSelectorNotExists('.suggestions');
        $this->client->submitForm('Affecter', ['assign_driver[driver]' => (string) $driver->getId()]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'Documents manquants ou expirés à la date de la course : carte professionnelle VTC.');
        self::assertSame(RideStatus::Booked, $this->findOne(Ride::class)->getStatus());
    }

    public function testExpiryAlertIsSentOnceToTheDriverWithACopy(): void
    {
        $driver = $this->createDriver();
        $driver->getDocument(DriverDocumentType::MedicalCertificate)?->renew(new \DateTimeImmutable('+10 days'), null, new \DateTimeImmutable());
        $this->entityManager()->flush();
        $documents = static::getContainer()->get(DriverDocuments::class);

        self::assertSame(1, $documents->sendExpiryAlerts());
        self::assertSame(0, $documents->sendExpiryAlerts());

        self::assertEmailCount(1);
        $email = self::sentEmail();
        self::assertEmailHeaderSame($email, 'subject', 'Visite médicale : expire le '.new \DateTimeImmutable('+10 days')->format('d/m/Y'));
        self::assertEmailAddressContains($email, 'cc', 'contact@vtc-manager.local');
        self::assertEmailHtmlBodyContains($email, 'Pensez à le renouveler');
    }

    public function testDriverDeclaresAnUnavailabilityThatBlocksAssignmentAndShowsOnThePlanning(): void
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer(), 'tomorrow 10:00');
        $this->logIn(User::forDriver($driver));

        $this->client->request('GET', '/chauffeur/indisponibilites');
        $this->client->submitForm('Enregistrer', [
            'unavailability_request[startsAt]' => new \DateTimeImmutable('tomorrow 09:00')->format('Y-m-d\TH:i'),
            'unavailability_request[endsAt]' => new \DateTimeImmutable('tomorrow 18:00')->format('Y-m-d\TH:i'),
            'unavailability_request[reason]' => 'Rendez-vous médical',
        ]);
        self::assertResponseRedirects('/chauffeur/indisponibilites');
        $this->client->followRedirect();
        self::assertSelectorTextContains('table', 'Rendez-vous médical');

        $this->logIn();
        $this->client->request('GET', '/admin/planning?semaine='.new \DateTimeImmutable('tomorrow')->format('o-\WW'));
        self::assertSelectorTextContains('.slot--absence', '09:00–18:00');

        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        self::assertSelectorNotExists('.suggestions');
        $this->client->submitForm('Affecter', ['assign_driver[driver]' => (string) $driver->getId()]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Ce chauffeur est indisponible');
    }

    public function testUnavailabilityOverAnAssignedRideIsRefused(): void
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer(), 'tomorrow 10:00');
        $this->workflow()->assign($ride, $driver);
        $this->logIn();

        $this->client->request('GET', '/admin/chauffeurs/'.$driver->getId().'/indisponibilites');
        $this->client->submitForm('Enregistrer', [
            'unavailability_request[startsAt]' => new \DateTimeImmutable('tomorrow 11:00')->format('Y-m-d\TH:i'),
            'unavailability_request[endsAt]' => new \DateTimeImmutable('tomorrow 20:00')->format('Y-m-d\TH:i'),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Courses déjà affectées pendant cette période : '.$ride->getReference());
        self::assertSame(0, $this->entityManager()->getRepository(DriverUnavailability::class)->count());
    }

    public function testDriverDeletesOnlyOwnUnavailabilities(): void
    {
        $other = $this->createDriver('ZZ-999-ZZ');
        $absence = new DriverUnavailability($other, new \DateTimeImmutable('+1 day'), new \DateTimeImmutable('+2 days'), null, new \DateTimeImmutable());
        $this->entityManager()->persist($absence);
        $this->entityManager()->flush();
        $this->logIn(User::forDriver($this->createDriver()));

        $this->client->request('POST', '/chauffeur/indisponibilites/'.$absence->getId().'/supprimer', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->entityManager()->getRepository(DriverUnavailability::class)->count());
    }
}

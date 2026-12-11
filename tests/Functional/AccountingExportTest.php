<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invoice;

final class AccountingExportTest extends AppWebTestCase
{
    public function testExportInvoicesAsCsv(): void
    {
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $workflow = $this->workflow();
        $workflow->assign($ride, $this->createDriver());
        $workflow->start($ride);
        $workflow->complete($ride);
        $invoice = $this->findOne(Invoice::class);
        $this->logIn();

        $today = new \DateTimeImmutable()->format('Y-m-d');
        $this->client->request('GET', \sprintf('/admin/exports/factures.csv?du=%s&au=%s', $today, $today));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');
        $lines = explode("\n", trim($this->streamedContent()));
        self::assertStringStartsWith("\u{FEFF}Numéro;Date;Client", $lines[0]);
        self::assertCount(2, $lines);
        self::assertStringStartsWith($invoice->getNumber().';', $lines[1]);
        self::assertStringEndsWith(';24,18;2,42;0,00;26,60;0,00;26,60;', $lines[1]);
    }

    public function testJournalIsEmptyOutsideThePeriod(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/exports/journal-ventes.csv?du=2020-01-01&au=2020-01-31');

        self::assertResponseIsSuccessful();
        self::assertSame("\u{FEFF}Journal;Date;Pièce;Compte;Libellé;Débit;Crédit", trim($this->streamedContent()));
    }

    public function testInvalidDateIsNotFound(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/exports/factures.csv?du=hier&au=2026-01-31');

        self::assertResponseStatusCodeSame(404);
    }

    private function streamedContent(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Booking\InvalidRideTransition;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Entity\DriverDocumentStatus;
use App\Entity\DriverDocumentType;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class DriverDocumentTest extends TestCase
{
    public function testStatusDependsOnTheDayChecked(): void
    {
        $document = new DriverDocument(new Driver(), DriverDocumentType::Insurance, new \DateTimeImmutable('2026-12-31 15:00'), null, new \DateTimeImmutable('2026-01-01'));

        self::assertSame('2026-12-31 00:00', $document->getExpiresOn()->format('Y-m-d H:i'));
        self::assertSame(DriverDocumentStatus::Valid, $document->statusOn(new \DateTimeImmutable('2026-11-30')));
        self::assertSame(DriverDocumentStatus::ExpiringSoon, $document->statusOn(new \DateTimeImmutable('2026-12-02 08:00')));
        self::assertSame(DriverDocumentStatus::ExpiringSoon, $document->statusOn(new \DateTimeImmutable('2026-12-31 23:59')), 'Valable jusqu\'au soir du dernier jour.');
        self::assertSame(DriverDocumentStatus::Expired, $document->statusOn(new \DateTimeImmutable('2027-01-01 00:00')));
    }

    public function testExpiryAlertIsSentOnceUntilRenewal(): void
    {
        $document = new DriverDocument(new Driver(), DriverDocumentType::VtcCard, new \DateTimeImmutable('2026-12-20'), null, new \DateTimeImmutable('2026-01-01'));
        $now = new \DateTimeImmutable('2026-12-01');

        self::assertFalse($document->needsExpiryAlert(new \DateTimeImmutable('2026-11-01')));
        self::assertTrue($document->needsExpiryAlert($now));
        $document->markExpiryAlertSent($now);
        self::assertFalse($document->needsExpiryAlert($now));

        $document->renew(new \DateTimeImmutable('2031-12-20'), null, $now);
        self::assertNull($document->getExpiryAlertSentAt());
        self::assertFalse($document->needsExpiryAlert($now));
    }

    public function testChecklistListsMissingAndExpiredDocuments(): void
    {
        $driver = new Driver();
        new DriverDocument($driver, DriverDocumentType::DrivingLicence, new \DateTimeImmutable('2030-01-01'), null, new \DateTimeImmutable('2026-01-01'));
        new DriverDocument($driver, DriverDocumentType::Insurance, new \DateTimeImmutable('2026-06-30'), null, new \DateTimeImmutable('2026-01-01'));

        self::assertSame(
            [DriverDocumentType::VtcCard, DriverDocumentType::MedicalCertificate, DriverDocumentType::Insurance],
            $driver->documentIssuesOn(new \DateTimeImmutable('2026-07-01')),
        );
    }

    public function testOneDocumentPerType(): void
    {
        $driver = new Driver();
        new DriverDocument($driver, DriverDocumentType::DrivingLicence, new \DateTimeImmutable('2030-01-01'), null, new \DateTimeImmutable());

        $this->expectException(\DomainException::class);
        new DriverDocument($driver, DriverDocumentType::DrivingLicence, new \DateTimeImmutable('2031-01-01'), null, new \DateTimeImmutable());
    }

    public function testAssignmentNeedsDocumentsValidOnTheDayOfTheRide(): void
    {
        $driver = RideFactory::driver();
        $driver->getDocument(DriverDocumentType::MedicalCertificate)?->renew(new \DateTimeImmutable('2026-12-23'), null, new \DateTimeImmutable('2026-01-01'));

        $this->expectException(InvalidRideTransition::class);
        $this->expectExceptionMessage('visite médicale');

        RideFactory::ride(pickupAt: '2026-12-24 09:00')->assign($driver);
    }
}

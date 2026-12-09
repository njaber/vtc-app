<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\InvoiceNumberGenerator;
use App\Repository\InvoiceRepository;
use PHPUnit\Framework\TestCase;

final class InvoiceNumberGeneratorTest extends TestCase
{
    public function testFirstNumberOfTheYear(): void
    {
        $generator = new InvoiceNumberGenerator($this->repositoryReturning(null));

        self::assertSame('F-2027-00001', $generator->next(new \DateTimeImmutable('2027-01-01')));
    }

    public function testIncrementsLastNumber(): void
    {
        $generator = new InvoiceNumberGenerator($this->repositoryReturning('F-2026-00041'));

        self::assertSame('F-2026-00042', $generator->next(new \DateTimeImmutable('2026-12-24')));
    }

    private function repositoryReturning(?string $lastNumber): InvoiceRepository
    {
        $repository = $this->createStub(InvoiceRepository::class);
        $repository->method('lastNumberForYear')->willReturn($lastNumber);

        return $repository;
    }
}

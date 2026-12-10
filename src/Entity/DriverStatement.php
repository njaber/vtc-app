<?php

declare(strict_types=1);

namespace App\Entity;

use App\Payroll\DriverEarnings;
use App\Repository\DriverStatementRepository;
use App\Shared\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DriverStatementRepository::class)]
#[ORM\UniqueConstraint(name: 'driver_statement_month', columns: ['driver_id', 'month'])]
class DriverStatement
{
    private const array MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Driver $driver;

    #[ORM\Column(length: 255)]
    private string $driverName;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $month;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $commissionRate;

    /** @var list<array{reference: string, completedAt: string, route: string, grossCents: int, netCents: int, commissionCents: int, earningsCents: int}> */
    #[ORM\Column(type: Types::JSON)]
    private array $lines;

    #[ORM\Column]
    private int $grossCents;

    #[ORM\Column]
    private int $netCents;

    #[ORM\Column]
    private int $commissionCents;

    #[ORM\Column]
    private int $earningsCents;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    public function __construct(string $number, Driver $driver, \DateTimeImmutable $month, DriverEarnings $earnings, \DateTimeImmutable $issuedAt)
    {
        if ('01' !== $month->format('d')) {
            throw new \InvalidArgumentException('Un relevé porte sur un mois entier.');
        }
        if (0 === $earnings->rideCount()) {
            throw new \DomainException('Aucune course sur le mois : pas de relevé.');
        }

        $this->number = $number;
        $this->driver = $driver;
        $this->driverName = $driver->getFullName();
        $this->month = $month->setTime(0, 0);
        $this->commissionRate = $earnings->commissionRate;
        $this->lines = [];
        foreach ($earnings->lines as $line) {
            $this->lines[] = [
                'reference' => $line->reference,
                'completedAt' => $line->completedAt->format('Y-m-d H:i'),
                'route' => $line->route,
                'grossCents' => $line->gross->cents,
                'netCents' => $line->net->cents,
                'commissionCents' => $line->commission->cents,
                'earningsCents' => $line->earnings->cents,
            ];
        }
        $this->grossCents = $earnings->gross->cents;
        $this->netCents = $earnings->net->cents;
        $this->commissionCents = $earnings->commission->cents;
        $this->earningsCents = $earnings->earnings->cents;
        $this->issuedAt = $issuedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getDriver(): Driver
    {
        return $this->driver;
    }

    public function getDriverName(): string
    {
        return $this->driverName;
    }

    public function getMonth(): \DateTimeImmutable
    {
        return $this->month;
    }

    public function getMonthLabel(): string
    {
        return self::MONTHS[(int) $this->month->format('n') - 1].' '.$this->month->format('Y');
    }

    public function getCommissionRate(): int
    {
        return $this->commissionRate;
    }

    /**
     * @return list<array{reference: string, completedAt: \DateTimeImmutable, route: string, gross: Money, net: Money, commission: Money, earnings: Money}>
     */
    public function getLines(): array
    {
        return array_map(static fn (array $line) => [
            'reference' => $line['reference'],
            'completedAt' => new \DateTimeImmutable($line['completedAt']),
            'route' => $line['route'],
            'gross' => Money::fromCents($line['grossCents']),
            'net' => Money::fromCents($line['netCents']),
            'commission' => Money::fromCents($line['commissionCents']),
            'earnings' => Money::fromCents($line['earningsCents']),
        ], $this->lines);
    }

    public function getRideCount(): int
    {
        return \count($this->lines);
    }

    public function getGross(): Money
    {
        return Money::fromCents($this->grossCents);
    }

    public function getNet(): Money
    {
        return Money::fromCents($this->netCents);
    }

    public function getCommission(): Money
    {
        return Money::fromCents($this->commissionCents);
    }

    public function getEarnings(): Money
    {
        return Money::fromCents($this->earningsCents);
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }
}

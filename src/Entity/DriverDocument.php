<?php

declare(strict_types=1);

namespace App\Entity;

use App\Compliance\StoredFile;
use App\Repository\DriverDocumentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DriverDocumentRepository::class)]
#[ORM\UniqueConstraint(columns: ['driver_id', 'type'])]
#[ORM\Index(columns: ['expires_on'])]
class DriverDocument
{
    public const string EXPIRY_WARNING = '+30 days';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'documents')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Driver $driver;

    #[ORM\Column(length: 30, enumType: DriverDocumentType::class)]
    private DriverDocumentType $type;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $expiresOn;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $fileName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $originalFileName = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $mimeType = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiryAlertSentAt = null;

    public function __construct(Driver $driver, DriverDocumentType $type, \DateTimeImmutable $expiresOn, ?StoredFile $file, \DateTimeImmutable $at)
    {
        $this->driver = $driver;
        $this->type = $type;
        $this->renew($expiresOn, $file, $at);
        $driver->addDocument($this);
    }

    public function renew(\DateTimeImmutable $expiresOn, ?StoredFile $file, \DateTimeImmutable $at): void
    {
        $this->expiresOn = $expiresOn->setTime(0, 0);
        if (null !== $file) {
            $this->fileName = $file->name;
            $this->originalFileName = $file->originalName;
            $this->mimeType = $file->mimeType;
        }
        $this->updatedAt = $at;
        $this->expiryAlertSentAt = null;
    }

    public function isValidOn(\DateTimeImmutable $day): bool
    {
        return $day->setTime(0, 0) <= $this->expiresOn;
    }

    public function statusOn(\DateTimeImmutable $day): DriverDocumentStatus
    {
        return match (true) {
            !$this->isValidOn($day) => DriverDocumentStatus::Expired,
            !$this->isValidOn($day->modify(self::EXPIRY_WARNING)) => DriverDocumentStatus::ExpiringSoon,
            default => DriverDocumentStatus::Valid,
        };
    }

    public function needsExpiryAlert(\DateTimeImmutable $now): bool
    {
        return null === $this->expiryAlertSentAt && DriverDocumentStatus::Valid !== $this->statusOn($now);
    }

    public function markExpiryAlertSent(\DateTimeImmutable $at): void
    {
        $this->expiryAlertSentAt ??= $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): Driver
    {
        return $this->driver;
    }

    public function getType(): DriverDocumentType
    {
        return $this->type;
    }

    public function getExpiresOn(): \DateTimeImmutable
    {
        return $this->expiresOn;
    }

    public function getFile(): ?StoredFile
    {
        return null === $this->fileName ? null : new StoredFile($this->fileName, (string) $this->originalFileName, (string) $this->mimeType);
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getExpiryAlertSentAt(): ?\DateTimeImmutable
    {
        return $this->expiryAlertSentAt;
    }
}

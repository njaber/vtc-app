<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use App\Security\TwoFactor\BackupCodes;
use Doctrine\ORM\Mapping as ORM;
use Scheb\TwoFactorBundle\Model\BackupCodeInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[UniqueEntity('email')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, TwoFactorInterface, BackupCodeInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles;

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $twoFactorEnabledAt = null;

    /** @var list<string> */
    #[ORM\Column(options: ['default' => '[]'])]
    private array $backupCodes = [];

    #[ORM\OneToOne]
    #[ORM\JoinColumn(unique: true, onDelete: 'CASCADE')]
    private ?Driver $driver = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(unique: true, onDelete: 'CASCADE')]
    private ?Customer $customer = null;

    /**
     * @param list<string> $roles
     */
    public function __construct(string $email, array $roles = ['ROLE_ADMIN'])
    {
        $this->email = mb_strtolower($email);
        $this->roles = $roles;
    }

    public static function forDriver(Driver $driver): self
    {
        $user = new self((string) $driver->getEmail(), ['ROLE_DRIVER']);
        $user->driver = $driver;

        return $user;
    }

    public static function forCustomer(Customer $customer): self
    {
        $user = new self((string) $customer->getEmail(), ['ROLE_CUSTOMER']);
        $user->customer = $customer;

        return $user;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getUserIdentifier(): string
    {
        if ('' === $this->email) {
            throw new \LogicException('Un compte doit avoir une adresse e-mail.');
        }

        return $this->email;
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    public function isEmailVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function markEmailAsVerified(\DateTimeImmutable $at): void
    {
        $this->emailVerifiedAt ??= $at;
    }

    public function getDriver(): ?Driver
    {
        return $this->driver;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    /**
     * @param list<string> $backupCodeHashes
     */
    public function enableTwoFactor(string $totpSecret, array $backupCodeHashes, \DateTimeImmutable $at): void
    {
        if ($this->isTotpAuthenticationEnabled()) {
            throw new \LogicException('La double authentification est déjà activée.');
        }

        $this->totpSecret = $totpSecret;
        $this->backupCodes = $backupCodeHashes;
        $this->twoFactorEnabledAt = $at;
    }

    public function disableTwoFactor(): void
    {
        $this->totpSecret = null;
        $this->backupCodes = [];
        $this->twoFactorEnabledAt = null;
    }

    /**
     * @param list<string> $backupCodeHashes
     */
    public function replaceBackupCodes(array $backupCodeHashes): void
    {
        if (!$this->isTotpAuthenticationEnabled()) {
            throw new \LogicException('La double authentification n\'est pas activée.');
        }

        $this->backupCodes = $backupCodeHashes;
    }

    public function getTwoFactorEnabledAt(): ?\DateTimeImmutable
    {
        return $this->twoFactorEnabledAt;
    }

    public function countBackupCodes(): int
    {
        return \count($this->backupCodes);
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return null !== $this->totpSecret;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->email;
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        return null === $this->totpSecret ? null : new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }

    public function isBackupCode(string $code): bool
    {
        return \in_array(BackupCodes::hash($code), $this->backupCodes, true);
    }

    public function invalidateBackupCode(string $code): void
    {
        $this->backupCodes = array_values(array_diff($this->backupCodes, [BackupCodes::hash($code)]));
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);
        $data["\0".self::class."\0totpSecret"] = null === $this->totpSecret ? null : hash('crc32c', $this->totpSecret);
        $data["\0".self::class."\0backupCodes"] = [];

        return $data;
    }
}

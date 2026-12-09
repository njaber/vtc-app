<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:user:create', description: 'Crée un compte d\'accès au back-office')]
final readonly class CreateUserCommand
{
    public function __construct(
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse e-mail de connexion')]
        string $email,
        #[Option('Mot de passe (demandé si absent)')]
        ?string $password = null,
    ): int {
        if (null !== $this->users->findOneBy(['email' => mb_strtolower($email)])) {
            $io->error('Ce compte existe déjà.');

            return Command::FAILURE;
        }

        $password ??= $io->askHidden('Mot de passe');
        if (!\is_string($password) || \strlen($password) < 8) {
            $io->error('Le mot de passe doit contenir au moins 8 caractères.');

            return Command::FAILURE;
        }

        $user = new User($email);
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $user->markEmailAsVerified($this->clock->now());
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(\sprintf('Compte %s créé.', $user->getEmail()));

        return Command::SUCCESS;
    }
}

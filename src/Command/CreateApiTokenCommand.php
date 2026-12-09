<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\UserRepository;
use App\Security\ApiTokenIssuer;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:api-token:create', description: 'Crée un jeton d\'accès à l\'API pour un compte')]
final readonly class CreateApiTokenCommand
{
    public function __construct(
        private UserRepository $users,
        private ApiTokenIssuer $issuer,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Adresse e-mail du compte')]
        string $email,
        #[Option('Nom du jeton')]
        string $name = 'Ligne de commande',
        #[Option('Durée de validité en jours (0 : sans expiration)')]
        int $days = 90,
    ): int {
        $user = $this->users->findOneBy(['email' => mb_strtolower($email)]);
        if (null === $user) {
            $io->error('Aucun compte avec cette adresse.');

            return Command::FAILURE;
        }

        $token = $this->issuer->issue($user, $name, $days > 0 ? $days : null);

        $io->success('Jeton créé. Il ne sera plus affiché :');
        $io->writeln($token);

        return Command::SUCCESS;
    }
}

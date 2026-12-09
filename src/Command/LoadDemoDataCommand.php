<?php

declare(strict_types=1);

namespace App\Command;

use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideWorkflow;
use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:demo:load', description: 'Vide la base et charge un jeu de données de démonstration')]
final readonly class LoadDemoDataCommand
{
    private const string ADMIN_EMAIL = 'admin@vtc.local';
    private const string ADMIN_PASSWORD = 'admin1234';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hasher,
        private RideBooker $booker,
        private RideWorkflow $workflow,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Ne pas demander de confirmation')] bool $force = false): int
    {
        if ('prod' === $this->environment) {
            $io->error('Commande interdite en production.');

            return Command::FAILURE;
        }

        if (!$force && !$io->confirm('Toutes les données seront effacées. Continuer ?', false)) {
            return Command::SUCCESS;
        }

        $this->purge();

        $admin = new User(self::ADMIN_EMAIL);
        $admin->setPassword($this->hasher->hashPassword($admin, self::ADMIN_PASSWORD));
        $this->entityManager->persist($admin);

        $customers = array_map($this->customer(...), [
            ['Claire', 'Martin', 'claire.martin@example.com', '06 12 34 56 78', null],
            ['Thomas', 'Bernard', 'thomas.bernard@example.com', '06 23 45 67 89', 'Bernard Conseil'],
            ['Sophie', 'Dubois', 'sophie.dubois@example.com', '07 34 56 78 90', null],
            ['Karim', 'Benali', 'karim.benali@example.com', '06 45 67 89 01', 'Atelier Benali'],
            ['Julie', 'Lefèvre', 'julie.lefevre@example.com', '07 56 78 90 12', null],
        ]);

        $drivers = array_map($this->driver(...), [
            ['Nicolas', 'Robert', 'nicolas.robert@example.com', '06 11 22 33 44', 'VTC-075-1001', 'Toyota Prius+', 'GA-101-AB', true],
            ['Amina', 'Diallo', 'amina.diallo@example.com', '06 22 33 44 55', 'VTC-077-1002', 'Mercedes Classe E', 'GB-202-CD', true],
            ['Lucas', 'Moreau', 'lucas.moreau@example.com', '06 33 44 55 66', 'VTC-092-1003', 'Tesla Model 3', 'GC-303-EF', false],
        ]);

        $this->entityManager->flush();

        $trips = [
            [0, '12 rue de Rivoli, Paris', 'Aéroport Paris-Charles de Gaulle', '+1 day 06:30', 34.0, true, 2],
            [1, 'Gare de Lyon, Paris', '45 avenue de la République, Montreuil', '+1 day 09:00', 8.5, false, 1],
            [2, '3 place de la Bastille, Paris', 'Aéroport Paris-Orly', '+2 days 14:15', 19.0, true, 3],
            [3, 'Place de l\'Hôtel de Ville, Meaux', 'La Défense, Puteaux', '+3 days 08:00', 52.3, false, 1],
            [4, '10 rue du Commerce, Melun', 'Gare de Marne-la-Vallée Chessy', '+4 days 17:45', 41.7, false, 4],
            [0, 'Gare Montparnasse, Paris', '8 rue Oberkampf, Paris', '+1 hour', 5.2, false, 1],
        ];

        $rides = [];
        foreach ($trips as [$c, $from, $to, $when, $km, $airport, $pax]) {
            $booking = new RideBooking();
            $booking->customer = $customers[$c];
            $booking->pickupAddress = $from;
            $booking->dropoffAddress = $to;
            $booking->pickupAt = new \DateTimeImmutable($when);
            $booking->distanceKm = $km;
            $booking->toAirport = $airport;
            $booking->passengers = $pax;
            $rides[] = $this->booker->book($booking);
        }

        $this->workflow->assign($rides[0], $drivers[0]);
        $this->workflow->assign($rides[1], $drivers[1]);
        $this->workflow->assign($rides[5], $drivers[1]);
        $this->workflow->start($rides[5]);
        $this->workflow->complete($rides[5]);
        $this->workflow->cancel($rides[4]);

        $io->success('Données de démonstration chargées.');
        $io->definitionList(
            ['Connexion' => self::ADMIN_EMAIL],
            ['Mot de passe' => self::ADMIN_PASSWORD],
        );

        return Command::SUCCESS;
    }

    private function purge(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('TRUNCATE invoice, ride, customer, driver, "user" RESTART IDENTITY CASCADE');
        $this->entityManager->clear();
    }

    /**
     * @param array{string, string, string, string, ?string} $data
     */
    private function customer(array $data): Customer
    {
        $customer = new Customer();
        [$first, $last, $email, $phone, $company] = $data;
        $customer->setFirstName($first);
        $customer->setLastName($last);
        $customer->setEmail($email);
        $customer->setPhone($phone);
        $customer->setCompany($company);
        $this->entityManager->persist($customer);

        return $customer;
    }

    /**
     * @param array{string, string, string, string, string, string, string, bool} $data
     */
    private function driver(array $data): Driver
    {
        $driver = new Driver();
        [$first, $last, $email, $phone, $card, $vehicle, $plate, $active] = $data;
        $driver->setFirstName($first);
        $driver->setLastName($last);
        $driver->setEmail($email);
        $driver->setPhone($phone);
        $driver->setVtcCardNumber($card);
        $driver->setVehicleModel($vehicle);
        $driver->setLicensePlate($plate);
        $driver->setActive($active);
        $this->entityManager->persist($driver);

        return $driver;
    }
}

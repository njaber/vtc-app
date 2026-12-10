<?php

declare(strict_types=1);

namespace App\Command;

use App\Billing\CreditNoteIssuer;
use App\Billing\PaymentData;
use App\Billing\PaymentRecorder;
use App\Billing\PaymentRefunder;
use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideWorkflow;
use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\PaymentMethod;
use App\Entity\Ride;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Entity\VehicleCategory;
use App\Security\AccountProvisioner;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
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
    private const string DRIVER_PASSWORD = 'chauffeur1234';
    private const string CUSTOMER_PASSWORD = 'client1234';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $hasher,
        private RideBooker $booker,
        private RideWorkflow $workflow,
        private AccountProvisioner $provisioner,
        private PaymentRecorder $payments,
        private CreditNoteIssuer $creditNotes,
        private PaymentRefunder $refunder,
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
        $admin->markEmailAsVerified(new \DateTimeImmutable());
        $this->entityManager->persist($admin);

        $customers = array_map($this->customer(...), [
            ['Claire', 'Martin', 'claire.martin@example.com', '06 12 34 56 78', null],
            ['Thomas', 'Bernard', 'thomas.bernard@example.com', '06 23 45 67 89', 'Bernard Conseil'],
            ['Sophie', 'Dubois', 'sophie.dubois@example.com', '07 34 56 78 90', null],
            ['Karim', 'Benali', 'karim.benali@example.com', '06 45 67 89 01', 'Atelier Benali'],
            ['Julie', 'Lefèvre', 'julie.lefevre@example.com', '07 56 78 90 12', null],
        ]);

        $drivers = array_map($this->driver(...), [
            ['Nicolas', 'Robert', 'nicolas.robert@example.com', '06 11 22 33 44', 'VTC-075-1001', ['Toyota Prius+', 'GA-101-AB', VehicleCategory::Standard], true],
            ['Amina', 'Diallo', 'amina.diallo@example.com', '06 22 33 44 55', 'VTC-077-1002', ['Mercedes Classe E', 'GB-202-CD', VehicleCategory::Business], true],
            ['Lucas', 'Moreau', 'lucas.moreau@example.com', '06 33 44 55 66', 'VTC-092-1003', ['Tesla Model 3', 'GC-303-EF', VehicleCategory::Standard], false],
            ['Sarah', 'Petit', 'sarah.petit@example.com', '06 44 55 66 77', 'VTC-093-1004', ['Mercedes Classe V', 'GD-404-GH', VehicleCategory::Van], true],
        ]);
        $this->vehicle('Peugeot 508', 'GE-505-IJ', VehicleCategory::Standard);

        $this->entityManager->flush();

        $this->provisioner->createForDriver($drivers[0], self::DRIVER_PASSWORD);
        $this->provisioner->createForDriver($drivers[1], self::DRIVER_PASSWORD);
        $this->provisioner->createForCustomer($customers[0], self::CUSTOMER_PASSWORD);

        $this->loadHistory($customers, [$drivers[0], $drivers[1], $drivers[3]]);
        Clock::set(new NativeClock());

        $trips = [
            [0, '12 rue de Rivoli, Paris', 'Aéroport Paris-Charles de Gaulle', '+1 day 06:30', 34.0, true, 2, VehicleCategory::Standard],
            [1, 'Gare de Lyon, Paris', '45 avenue de la République, Montreuil', '+1 day 09:00', 8.5, false, 1, VehicleCategory::Business],
            [2, '3 place de la Bastille, Paris', 'Aéroport Paris-Orly', '+2 days 14:15', 19.0, true, 6, VehicleCategory::Van],
            [3, 'Place de l\'Hôtel de Ville, Meaux', 'La Défense, Puteaux', '+3 days 08:00', 52.3, false, 1, VehicleCategory::Business],
            [4, '10 rue du Commerce, Melun', 'Gare de Marne-la-Vallée Chessy', '+4 days 17:45', 41.7, false, 4, VehicleCategory::Standard],
            [0, 'Gare Montparnasse, Paris', '8 rue Oberkampf, Paris', '+1 hour', 5.2, false, 1, VehicleCategory::Business],
        ];

        $rides = [];
        foreach ($trips as [$c, $from, $to, $when, $km, $airport, $pax, $category]) {
            $rides[] = $this->book($customers[$c], $from, $to, $when, $km, $airport, $pax, $category);
        }

        $this->workflow->assign($rides[0], $drivers[0]);
        $this->workflow->assign($rides[1], $drivers[1]);
        $this->workflow->assign($rides[5], $drivers[1]);
        $this->workflow->start($rides[5]);
        $this->workflow->complete($rides[5]);
        $this->workflow->cancel($rides[4]);

        $io->success('Données de démonstration chargées.');
        $io->table(['Profil', 'E-mail', 'Mot de passe'], [
            ['Administrateur', self::ADMIN_EMAIL, self::ADMIN_PASSWORD],
            ['Chauffeur', $drivers[0]->getEmail(), self::DRIVER_PASSWORD],
            ['Chauffeur', $drivers[1]->getEmail(), self::DRIVER_PASSWORD],
            ['Client', $customers[0]->getEmail(), self::CUSTOMER_PASSWORD],
        ]);
        $io->note('Les e-mails de démonstration attendent dans la file : bin/console messenger:consume async, puis http://127.0.0.1:8025 (Mailpit).');

        return Command::SUCCESS;
    }

    /**
     * @param list<Customer> $customers
     * @param list<Driver>   $drivers
     */
    private function loadHistory(array $customers, array $drivers): void
    {
        $routes = [
            ['Aéroport Paris-Charles de Gaulle', '12 rue de Rivoli, Paris', 33.5, true],
            ['La Défense, Puteaux', 'Gare du Nord, Paris', 11.2, false],
            ['Gare de Meaux', 'Aéroport Paris-Orly', 68.0, true],
            ['3 place de la Bastille, Paris', 'Vincennes', 7.4, false],
            ['Gare de Lyon, Paris', 'Boulogne-Billancourt', 12.8, false],
            ['10 rue du Commerce, Melun', 'Gare de Lyon, Paris', 46.5, false],
            ['Aéroport Paris-Orly', 'Gare Montparnasse, Paris', 18.3, true],
            ['Place de l\'Hôtel de Ville, Meaux', 'Gare de Marne-la-Vallée Chessy', 24.1, false],
        ];
        $methods = [PaymentMethod::Card, PaymentMethod::Card, PaymentMethod::Transfer, PaymentMethod::Cash];
        $today = new \DateTimeImmutable('today');

        $cancelled = null;

        mt_srand(77);
        for ($daysAgo = 175; $daysAgo >= 2; $daysAgo -= mt_rand(3, 9)) {
            [$from, $to, $km, $airport] = $routes[mt_rand(0, \count($routes) - 1)];
            $pickupAt = $today->modify(\sprintf('-%d days %02d:%02d', $daysAgo, mt_rand(6, 21), 15 * mt_rand(0, 3)));

            Clock::set(new MockClock($pickupAt->modify('-2 days')));
            $driver = $drivers[mt_rand(0, \count($drivers) - 1)];
            $category = $driver->getVehicle()?->getCategory() ?? VehicleCategory::Standard;
            $ride = $this->book($customers[mt_rand(0, \count($customers) - 1)], $from, $to, $pickupAt->format('Y-m-d H:i'), $km, $airport, mt_rand(1, $category->seats() - 1), $category);
            $this->workflow->assign($ride, $driver);

            Clock::set(new MockClock($pickupAt));
            $this->workflow->start($ride);
            Clock::set(new MockClock($pickupAt->modify(\sprintf('+%d minutes', (int) ($km * 2) + 10))));
            $this->workflow->complete($ride);
            $this->entityManager->refresh($ride);

            $invoice = $ride->getInvoice();
            if (null === $invoice || ($daysAgo < 20 && 0 === mt_rand(0, 2))) {
                continue;
            }

            $paidAt = $pickupAt->modify(\sprintf('+%d days', mt_rand(0, 12)))->setTime(0, 0);
            if ($paidAt > $today) {
                continue;
            }

            Clock::set(new MockClock($paidAt->setTime(18, 0)));
            $payment = new PaymentData();
            $payment->amountCents = 0 === mt_rand(0, 9) ? intdiv($invoice->getBalance()->cents, 2) : $invoice->getBalance()->cents;
            $payment->method = $methods[mt_rand(0, \count($methods) - 1)];
            $payment->paidAt = $paidAt;
            $this->payments->record($invoice, $payment);

            if (null === $cancelled && $daysAgo < 60) {
                $cancelled = $invoice;
                Clock::set(new MockClock($paidAt->modify('+3 days 10:00')));
                $this->creditNotes->cancel($invoice, 'Course facturée deux fois : déjà réglée sur la facture précédente.');
                foreach ($invoice->getPayments() as $refundable) {
                    $this->refunder->refund($refundable);
                }
            }
        }
    }

    private function purge(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('TRUNCATE api_token, payment, credit_note, invoice, ride, "user", customer, driver, vehicle, messenger_messages RESTART IDENTITY CASCADE');
        $this->entityManager->clear();
    }

    private function book(Customer $customer, string $from, string $to, string $when, float $km, bool $airport, int $passengers, VehicleCategory $category): Ride
    {
        $booking = new RideBooking();
        $booking->customer = $customer;
        $booking->pickupAddress = $from;
        $booking->dropoffAddress = $to;
        $booking->pickupAt = new \DateTimeImmutable($when);
        $booking->distanceKm = $km;
        $booking->toAirport = $airport;
        $booking->passengers = $passengers;
        $booking->vehicleCategory = $category;

        return $this->booker->book($booking);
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
     * @param array{string, string, string, string, string, array{string, string, VehicleCategory}, bool} $data
     */
    private function driver(array $data): Driver
    {
        $driver = new Driver();
        [$first, $last, $email, $phone, $card, $vehicle, $active] = $data;
        $driver->setFirstName($first);
        $driver->setLastName($last);
        $driver->setEmail($email);
        $driver->setPhone($phone);
        $driver->setVtcCardNumber($card);
        $driver->setVehicle($this->vehicle(...$vehicle));
        $driver->setActive($active);
        $this->entityManager->persist($driver);

        return $driver;
    }

    private function vehicle(string $model, string $plate, VehicleCategory $category): Vehicle
    {
        $vehicle = new Vehicle();
        $vehicle->setModel($model);
        $vehicle->setLicensePlate($plate);
        $vehicle->setCategory($category);
        $this->entityManager->persist($vehicle);

        return $vehicle;
    }
}

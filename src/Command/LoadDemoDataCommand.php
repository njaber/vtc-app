<?php

declare(strict_types=1);

namespace App\Command;

use App\Billing\CreditNoteIssuer;
use App\Billing\MonthlyInvoicing;
use App\Billing\OnlinePayment\CheckoutPurpose;
use App\Billing\OnlinePayment\CompletedCheckout;
use App\Billing\PaymentData;
use App\Billing\PaymentRecorder;
use App\Billing\PaymentRefunder;
use App\Billing\RideExpenseData;
use App\Billing\RideExpenses;
use App\Booking\RecurringRides;
use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideSeriesRequest;
use App\Booking\RideWorkflow;
use App\Dispatch\Unavailabilities;
use App\Dispatch\UnavailabilityRequest;
use App\Entity\BusinessAccount;
use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Entity\DriverDocumentType;
use App\Entity\Invoice;
use App\Entity\MaintenanceType;
use App\Entity\PaymentMethod;
use App\Entity\PromoCode;
use App\Entity\Quote;
use App\Entity\Ride;
use App\Entity\RideExpenseType;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Entity\VehicleCategory;
use App\Fleet\MaintenanceCompletion;
use App\Fleet\VehicleMaintenance;
use App\Payroll\DriverStatements;
use App\Quoting\QuoteIssuer;
use App\Quoting\QuoteRequest;
use App\Quoting\QuoteResponses;
use App\Rating\RideRater;
use App\Security\AccountProvisioner;
use App\Tipping\Tips;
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
        private MonthlyInvoicing $monthlyInvoicing,
        private RideRater $rater,
        private DriverStatements $payroll,
        private RecurringRides $recurringRides,
        private Unavailabilities $unavailabilities,
        private QuoteIssuer $quotes,
        private QuoteResponses $quoteResponses,
        private RideExpenses $expenses,
        private Tips $tips,
        private VehicleMaintenance $maintenance,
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

        $account = new BusinessAccount();
        $account->setName('Bernard Conseil');
        $account->setBillingEmail('comptabilite@bernard-conseil.example');
        $account->setBillingAddress("18 rue de la Boétie\n75008 Paris");
        $account->setSiret('812 345 678 00021');
        $account->setVatNumber('FR40812345678');
        $this->entityManager->persist($account);
        $customers[1]->setBusinessAccount($account);

        $this->promoCode('BIENVENUE10', 'Remise de bienvenue', percent: 10);
        $this->promoCode('NOEL', 'Opération de fin d\'année', cents: 500, from: 'first day of this month', until: 'last day of next month', maxUses: 50);
        $this->promoCode('ETE', 'Opération estivale (terminée)', percent: 15, from: 'first day of -6 months', until: 'last day of -4 months');

        $drivers = array_map($this->driver(...), [
            ['Nicolas', 'Robert', 'nicolas.robert@example.com', '06 11 22 33 44', 'VTC-075-1001', ['Toyota Prius+', 'GA-101-AB', VehicleCategory::Standard], true],
            ['Amina', 'Diallo', 'amina.diallo@example.com', '06 22 33 44 55', 'VTC-077-1002', ['Mercedes Classe E', 'GB-202-CD', VehicleCategory::Business], true],
            ['Lucas', 'Moreau', 'lucas.moreau@example.com', '06 33 44 55 66', 'VTC-092-1003', ['Tesla Model 3', 'GC-303-EF', VehicleCategory::Standard], false],
            ['Sarah', 'Petit', 'sarah.petit@example.com', '06 44 55 66 77', 'VTC-093-1004', ['Mercedes Classe V', 'GD-404-GH', VehicleCategory::Van], true],
        ]);
        $spare = $this->vehicle('Peugeot 508', 'GE-505-IJ', VehicleCategory::Standard);
        $drivers[3]->getDocument(DriverDocumentType::Insurance)?->renew(new \DateTimeImmutable('+20 days'), null, new \DateTimeImmutable());

        $this->entityManager->flush();

        $this->provisioner->createForDriver($drivers[0], self::DRIVER_PASSWORD);
        $this->provisioner->createForDriver($drivers[1], self::DRIVER_PASSWORD);
        $this->provisioner->createForCustomer($customers[0], self::CUSTOMER_PASSWORD);

        $this->loadHistory($customers, [$drivers[0], $drivers[1], $drivers[3]]);
        Clock::set(new NativeClock());
        $this->loadFleet($drivers, $spare);

        $trips = [
            [0, '12 rue de Rivoli, Paris', 'Aéroport Paris-Charles de Gaulle', '+1 day 06:30', 34.0, true, 2, VehicleCategory::Standard, 'NOEL'],
            [1, 'Gare de Lyon, Paris', '45 avenue de la République, Montreuil', '+1 day 09:00', 8.5, false, 1, VehicleCategory::Business],
            [2, '3 place de la Bastille, Paris', 'Aéroport Paris-Orly', '+2 days 14:15', 19.0, true, 6, VehicleCategory::Van],
            [3, 'Place de l\'Hôtel de Ville, Meaux', 'La Défense, Puteaux', '+3 days 08:00', 52.3, false, 1, VehicleCategory::Business],
            [4, '10 rue du Commerce, Melun', 'Gare de Marne-la-Vallée Chessy', '+4 days 17:45', 41.7, false, 4, VehicleCategory::Standard],
            [0, 'Gare Montparnasse, Paris', '8 rue Oberkampf, Paris', '+1 hour', 5.2, false, 1, VehicleCategory::Business],
            [0, 'Gare de l\'Est, Paris', 'Stade de France, Saint-Denis', '+20 minutes', 9.8, false, 3, VehicleCategory::Standard],
            [3, 'Gare du Nord, Paris', 'Aéroport Paris-Charles de Gaulle', '+2 days 07:30', 31.5, true, 2, VehicleCategory::Standard, null, ['Place de la République, Paris']],
        ];

        $rides = [];
        foreach ($trips as $trip) {
            [$c, $from, $to, $when, $km, $airport, $pax, $category] = $trip;
            $rides[] = $this->book($customers[$c], $from, $to, $when, $km, $airport, $pax, $category, $trip[8] ?? null, $trip[9] ?? []);
        }

        $this->workflow->assign($rides[0], $drivers[0]);
        $this->workflow->assign($rides[1], $drivers[1]);
        $this->workflow->assign($rides[5], $drivers[1]);
        $this->workflow->start($rides[5]);
        $this->workflow->complete($rides[5], waitingMinutes: 12);
        $this->workflow->cancel($rides[4]);
        $this->workflow->assign($rides[6], $drivers[0]);
        $this->workflow->start($rides[6]);
        $toll = new RideExpenseData();
        $toll->type = RideExpenseType::Toll;
        $toll->amountCents = 310;
        $toll->description = 'A1 Saint-Denis';
        $this->expenses->declare($rides[6], $toll);

        $commute = new RideSeriesRequest();
        $commute->pickupAddress = '12 rue de Rivoli, Paris';
        $commute->dropoffAddress = 'La Défense, Puteaux';
        $commute->distanceKm = 11.4;
        $commute->weekdays = [1, 2, 3, 4, 5];
        $commute->time = new \DateTimeImmutable('08:00');
        $commute->startsOn = new \DateTimeImmutable('+2 days');
        $commute->notes = 'Trajet domicile-bureau';
        $this->recurringRides->create($customers[0], $commute);

        $holidays = UnavailabilityRequest::wholeDay(new \DateTimeImmutable('monday next week'));
        $holidays->endsAt = $holidays->startsAt?->modify('+3 days');
        $holidays->reason = 'Congés';
        $this->unavailabilities->declare($drivers[3], $holidays);

        $this->quote(null, ['Paul', 'Durand', 'paul.durand@example.com', '06 98 76 54 32', 'Durand Événements'], 'Place de la Concorde, Paris', 'Château de Versailles', '+10 days 18:30', 22.4, VehicleCategory::Van, 7, ['Tour Eiffel, Paris']);
        $accepted = $this->quote($customers[4], null, '10 rue du Commerce, Melun', 'Aéroport Paris-Orly', '+6 days 05:45', 38.9, VehicleCategory::Business, 2);
        $this->quoteResponses->accept($accepted);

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

        $comments = [null, null, 'Chauffeur ponctuel et très aimable.', 'Voiture impeccable, conduite souple.', 'Parfait, merci !', 'Un peu de retard mais trajet agréable.'];
        $cancelled = null;
        $noShow = null;
        $month = null;

        mt_srand(77);
        for ($daysAgo = 175; $daysAgo >= 2; $daysAgo -= mt_rand(3, 9)) {
            [$from, $to, $km, $airport] = $routes[mt_rand(0, \count($routes) - 1)];
            $pickupAt = $today->modify(\sprintf('-%d days %02d:%02d', $daysAgo, mt_rand(6, 21), 15 * mt_rand(0, 3)));

            if (null !== $month && $pickupAt->format('Y-m') !== $month) {
                $this->issueMonthlyInvoices($pickupAt->modify('first day of this month 06:00'), $today);
            }
            $month = $pickupAt->format('Y-m');

            Clock::set(new MockClock($pickupAt->modify('-2 days')));
            $driver = $drivers[mt_rand(0, \count($drivers) - 1)];
            $category = $driver->getVehicle()?->getCategory() ?? VehicleCategory::Standard;
            $ride = $this->book($customers[mt_rand(0, \count($customers) - 1)], $from, $to, $pickupAt->format('Y-m-d H:i'), $km, $airport, mt_rand(1, $category->seats() - 1), $category, 0 === mt_rand(0, 4) ? 'BIENVENUE10' : null);
            $this->workflow->assign($ride, $driver);

            if (null === $noShow && $daysAgo < 45) {
                $noShow = $ride;
                Clock::set(new MockClock($pickupAt->modify('+25 minutes')));
                $this->workflow->markNoShow($ride);
                continue;
            }

            Clock::set(new MockClock($pickupAt));
            $this->workflow->start($ride);
            $toll = null;
            if ($airport) {
                $expense = new RideExpenseData();
                $expense->type = $km > 30 ? RideExpenseType::Toll : RideExpenseType::Parking;
                $expense->amountCents = $km > 30 ? 680 : 450;
                $expense->description = $km > 30 ? 'Autoroute A1' : 'Dépose-minute';
                $toll = $this->expenses->declare($ride, $expense);
            }
            Clock::set(new MockClock($pickupAt->modify(\sprintf('+%d minutes', (int) ($km * 2) + 10))));
            $this->workflow->complete($ride);
            if (null !== $toll) {
                Clock::set(new MockClock($pickupAt->modify('+4 hours')));
                $this->expenses->approve($toll);
            }
            $this->entityManager->refresh($ride);

            if (mt_rand(0, 9) < 6) {
                Clock::set(new MockClock($pickupAt->modify('+1 day 09:00')));
                $stars = [5, 5, 5, 4, 4, 3][mt_rand(0, 5)];
                $this->rater->rate($ride, $stars, $comments[mt_rand(0, \count($comments) - 1)]);
                if (5 === $stars && 0 === mt_rand(0, 1)) {
                    $this->tips->record(new CompletedCheckout(CheckoutPurpose::Tip, (int) $ride->getId(), 100 * [2, 5, 10][mt_rand(0, 2)], 'pi_demo_tip_'.$ride->getId(), $pickupAt->modify('+1 day 09:05')));
                }
            }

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

    /**
     * @param list<Driver> $drivers
     */
    private function loadFleet(array $drivers, Vehicle $spare): void
    {
        $today = new \DateTimeImmutable('today');
        foreach ([[58_400, 0], [121_900, 1], [33_200, 2], [87_650, 3]] as [$km, $index]) {
            $drivers[$index]->getVehicle()?->setMileageKm($km);
        }

        $prius = $drivers[0]->getVehicle() ?? throw new \LogicException('Véhicule manquant.');
        $prius->scheduleMaintenance(MaintenanceType::OilChange, $today->modify('+4 months'), 60_000);
        $prius->scheduleMaintenance(MaintenanceType::TechnicalInspection, $today->modify('+20 days'), null);

        $classE = $drivers[1]->getVehicle() ?? throw new \LogicException('Véhicule manquant.');
        $service = $classE->scheduleMaintenance(MaintenanceType::Service, $today->modify('-3 months'), 120_000);
        $classE->scheduleMaintenance(MaintenanceType::Tyres, null, 125_000, 'Pneus hiver');
        $classV = $drivers[3]->getVehicle() ?? throw new \LogicException('Véhicule manquant.');
        $classV->scheduleMaintenance(MaintenanceType::TechnicalInspection, $today->modify('+2 months'), null);
        $spare->setMileageKm(142_300);
        $this->entityManager->flush();

        $done = new MaintenanceCompletion();
        $done->doneOn = $today->modify('-3 months +2 days');
        $done->doneKm = 119_400;
        $done->costCents = 42_000;
        $this->maintenance->complete($service, $done);
        $this->maintenance->putOutOfService($spare, 'Carrosserie arrière à reprendre après un accrochage');
    }

    private function issueMonthlyInvoices(\DateTimeImmutable $at, \DateTimeImmutable $today): void
    {
        Clock::set(new MockClock($at));
        foreach ($this->monthlyInvoicing->issueForPastMonths() as $invoice) {
            $this->payBusinessInvoice($invoice, $today);
        }

        Clock::set(new MockClock($at->setTime(7, 0)));
        $this->payroll->issueForMonth($at->modify('-1 month'));
    }

    private function payBusinessInvoice(Invoice $invoice, \DateTimeImmutable $today): void
    {
        $paidAt = $invoice->getIssuedAt()->modify('+26 days')->setTime(0, 0);
        if ($paidAt > $today) {
            return;
        }

        Clock::set(new MockClock($paidAt->setTime(11, 0)));
        $payment = new PaymentData();
        $payment->amountCents = $invoice->getBalance()->cents;
        $payment->method = PaymentMethod::Transfer;
        $payment->paidAt = $paidAt;
        $payment->reference = 'VIR BERNARD CONSEIL '.$invoice->getNumber();
        $this->payments->record($invoice, $payment);
    }

    private function promoCode(string $code, string $description, ?int $percent = null, ?int $cents = null, ?string $from = null, ?string $until = null, ?int $maxUses = null): void
    {
        $promoCode = new PromoCode();
        $promoCode->setCode($code);
        $promoCode->setDescription($description);
        $promoCode->setDiscountPercent($percent);
        $promoCode->setDiscountCents($cents);
        $promoCode->setValidFrom(null === $from ? null : new \DateTimeImmutable($from)->setTime(0, 0));
        $promoCode->setValidUntil(null === $until ? null : new \DateTimeImmutable($until)->setTime(0, 0));
        $promoCode->setMaxUses($maxUses);
        $this->entityManager->persist($promoCode);
    }

    private function purge(): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('TRUNCATE tip, ride_expense, maintenance_item, audit_log, webhook_delivery, webhook_endpoint, api_token, driver_document, driver_unavailability, quote, payment, promo_code, driver_statement, ride_series, credit_note, invoice, ride, "user", customer, business_account, driver, vehicle, messenger_messages RESTART IDENTITY CASCADE');
        $this->entityManager->clear();
    }

    /**
     * @param list<string> $stops
     */
    private function book(Customer $customer, string $from, string $to, string $when, float $km, bool $airport, int $passengers, VehicleCategory $category, ?string $promoCode = null, array $stops = []): Ride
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
        $booking->promoCode = $promoCode;
        $booking->stops = $stops;

        return $this->booker->book($booking);
    }

    /**
     * @param array{string, string, string, string, ?string}|null $prospect
     * @param list<string>                                        $stops
     */
    private function quote(?Customer $customer, ?array $prospect, string $from, string $to, string $when, float $km, VehicleCategory $category, int $passengers, array $stops = []): Quote
    {
        $request = new QuoteRequest();
        $request->customer = $customer;
        if (null !== $prospect) {
            [$request->firstName, $request->lastName, $request->email, $request->phone, $request->company] = $prospect;
        }
        $request->pickupAddress = $from;
        $request->stops = $stops;
        $request->dropoffAddress = $to;
        $request->pickupAt = new \DateTimeImmutable($when);
        $request->distanceKm = $km;
        $request->vehicleCategory = $category;
        $request->passengers = $passengers;

        return $this->quotes->issue($request);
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
        $customer->setSmsNotifications(null === $company);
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
        foreach (DriverDocumentType::cases() as $type) {
            new DriverDocument($driver, $type, new \DateTimeImmutable('+2 years')->modify('last day of december'), null, new \DateTimeImmutable());
        }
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

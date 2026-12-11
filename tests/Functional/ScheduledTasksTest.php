<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Billing\InvoiceReminders;
use App\Booking\RideReminders;
use App\Entity\ApiToken;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\User;
use App\Repository\ApiTokenRepository;
use App\Scheduling\MainSchedule;
use App\Scheduling\Message\ExpireQuotes;
use App\Scheduling\Message\GenerateRecurringRides;
use App\Scheduling\Message\IssueDriverStatements;
use App\Scheduling\Message\IssueMonthlyInvoices;
use App\Scheduling\Message\PurgeExpiredApiTokens;
use App\Scheduling\Message\PurgeHistory;
use App\Scheduling\Message\SendDocumentExpiryAlerts;
use App\Scheduling\Message\SendInvoiceReminders;
use App\Scheduling\Message\SendMaintenanceAlerts;
use App\Scheduling\Message\SendRatingRequests;
use App\Scheduling\Message\SendRideReminders;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Scheduler\RecurringMessage;

final class ScheduledTasksTest extends AppWebTestCase
{
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testScheduleDeclaresAllTasks(): void
    {
        $schedule = static::getContainer()->get(MainSchedule::class)->getSchedule();

        $messages = array_map(
            static fn (RecurringMessage $m) => iterator_to_array($m->getMessages(new \Symfony\Component\Scheduler\Generator\MessageContext('default', 'x', $m->getTrigger(), new \DateTimeImmutable())))[0]::class,
            $schedule->getRecurringMessages(),
        );

        self::assertSame([SendRideReminders::class, GenerateRecurringRides::class, IssueMonthlyInvoices::class, IssueDriverStatements::class, SendDocumentExpiryAlerts::class, SendInvoiceReminders::class, SendRatingRequests::class, PurgeExpiredApiTokens::class, ExpireQuotes::class, PurgeHistory::class, SendMaintenanceAlerts::class], $messages);
    }

    public function testRideRemindersAreSentOnceForTomorrowRides(): void
    {
        $customer = $this->createCustomer();
        Clock::set(new MockClock('-2 days'));
        $tomorrow = $this->bookRide($customer, '+20 hours');
        $nextWeek = $this->bookRide($customer, '+9 days');
        Clock::set(new NativeClock());
        $justBooked = $this->bookRide($customer, '+3 hours');
        $reminders = static::getContainer()->get(RideReminders::class);

        self::assertSame(1, $reminders->sendDue());
        self::assertSame(0, $reminders->sendDue());

        self::assertNotNull($this->findOne(Ride::class, ['id' => $tomorrow->getId()])->getReminderSentAt());
        self::assertNull($this->findOne(Ride::class, ['id' => $nextWeek->getId()])->getReminderSentAt());
        self::assertNull($this->findOne(Ride::class, ['id' => $justBooked->getId()])->getReminderSentAt());
        self::assertEmailCount(4);
        self::assertEmailHeaderSame(self::sentEmail(3), 'subject', 'Rappel : votre course du '.$tomorrow->getPickupAt()->format('d/m \à H:i'));
    }

    public function testUnpaidInvoicesAreReminded(): void
    {
        Clock::set(new MockClock('-20 days'));
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $workflow = $this->workflow();
        $workflow->assign($ride, $this->createDriver());
        $workflow->start($ride);
        $workflow->complete($ride);
        Clock::set(new NativeClock());

        self::assertSame(1, static::getContainer()->get(InvoiceReminders::class)->sendDue());

        $invoice = $this->findOne(Invoice::class);
        self::assertSame(1, $invoice->getReminderCount());
        $email = self::sentEmail(\count(self::getMailerMessages()) - 1);
        self::assertEmailHeaderSame($email, 'subject', 'Rappel : facture '.$invoice->getNumber().' en attente de règlement');
        self::assertEmailAttachmentCount($email, 1);
    }

    public function testExpiredApiTokensArePurged(): void
    {
        $user = new User('admin@test.local');
        $user->setPassword('!');
        $this->entityManager()->persist($user);
        $this->entityManager()->persist(new ApiToken($user, 'expiré', 'vtc_a', new \DateTimeImmutable('-40 days'), new \DateTimeImmutable('-10 days')));
        $this->entityManager()->persist(new ApiToken($user, 'valide', 'vtc_b', new \DateTimeImmutable('-1 day'), new \DateTimeImmutable('+10 days')));
        $this->entityManager()->persist(new ApiToken($user, 'permanent', 'vtc_c', new \DateTimeImmutable('-1 day')));
        $this->entityManager()->flush();

        $deleted = static::getContainer()->get(ApiTokenRepository::class)->deleteExpiredBefore(new \DateTimeImmutable());

        self::assertSame(1, $deleted);
        self::assertSame(['permanent', 'valide'], array_map(static fn (ApiToken $t) => $t->getName(), static::getContainer()->get(ApiTokenRepository::class)->findBy([], ['name' => 'ASC'])));
    }
}

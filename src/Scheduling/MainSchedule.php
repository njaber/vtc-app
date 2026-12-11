<?php

declare(strict_types=1);

namespace App\Scheduling;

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
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

#[AsSchedule]
final readonly class MainSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
        private LockFactory $lockFactory,
    ) {
    }

    public function getSchedule(): Schedule
    {
        return new Schedule()
            ->add(
                RecurringMessage::every('15 minutes', new SendRideReminders()),
                RecurringMessage::every('1 day', new GenerateRecurringRides(), from: '05:00'),
                RecurringMessage::every('1 day', new IssueMonthlyInvoices(), from: '06:00'),
                RecurringMessage::every('1 day', new IssueDriverStatements(), from: '07:00'),
                RecurringMessage::every('1 day', new SendDocumentExpiryAlerts(), from: '08:00'),
                RecurringMessage::every('1 day', new SendInvoiceReminders(), from: '09:00'),
                RecurringMessage::every('1 hour', new SendRatingRequests(), from: '00:05'),
                RecurringMessage::every('1 day', new PurgeExpiredApiTokens(), from: '03:30'),
                RecurringMessage::every('1 hour', new ExpireQuotes(), from: '00:10'),
                RecurringMessage::every('1 day', new PurgeHistory(), from: '03:45'),
                RecurringMessage::every('1 day', new SendMaintenanceAlerts(), from: '08:15'),
            )
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->lock($this->lockFactory->createLock('scheduler-main'));
    }
}

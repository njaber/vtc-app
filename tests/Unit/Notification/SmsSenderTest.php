<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification;

use App\Booking\RideMarkingStore;
use App\Entity\Ride;
use App\Notification\Message\RideNotificationType;
use App\Notification\SmsSender;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Notifier\Message\MessageInterface;
use Symfony\Component\Notifier\Message\SentMessage;
use Symfony\Component\Notifier\Message\SmsMessage;
use Symfony\Component\Notifier\TexterInterface;

final class SmsSenderTest extends TestCase
{
    /** @var list<SmsMessage> */
    private array $sent = [];

    protected function setUp(): void
    {
        $this->sent = [];
    }

    public function record(SmsMessage $message): void
    {
        $this->sent[] = $message;
    }

    public function testAssignmentNotifiesDriverAndConsentingCustomer(): void
    {
        $ride = $this->assignedRide(customerAcceptsSms: true);

        self::assertSame(2, $this->sender()->sendRideNotification($ride, RideNotificationType::Assigned));
        self::assertSame('+33612345678', $this->sent[0]->getPhone());
        self::assertStringContainsString('Nicolas vous prendra en charge le 24/12 à 09:00', $this->sent[0]->getSubject());
        self::assertStringContainsString('Toyota Prius+', $this->sent[0]->getSubject());
        self::assertSame('+33611223344', $this->sent[1]->getPhone());
        self::assertStringContainsString('Nouvelle course C-000042', $this->sent[1]->getSubject());
    }

    public function testCustomerWithoutConsentGetsNoSms(): void
    {
        $ride = $this->assignedRide(customerAcceptsSms: false);

        self::assertSame(1, $this->sender()->sendRideNotification($ride, RideNotificationType::Assigned));
        self::assertSame('+33611223344', $this->sent[0]->getPhone());
    }

    public function testBookingConfirmationIsEmailOnly(): void
    {
        $ride = $this->assignedRide(customerAcceptsSms: true);

        self::assertSame(0, $this->sender()->sendRideNotification($ride, RideNotificationType::Booked));
        self::assertNull(SmsSender::driverText($ride, RideNotificationType::Reminder));
    }

    private function assignedRide(bool $customerAcceptsSms): Ride
    {
        $ride = RideFactory::ride();
        $ride->getCustomer()->setSmsNotifications($customerAcceptsSms);
        $driver = RideFactory::driver();
        $driver->setPhone('06 11 22 33 44');
        RideFactory::stateMachine()->apply($ride, 'assign', [RideMarkingStore::DRIVER => $driver, RideMarkingStore::AT => new \DateTimeImmutable('2026-12-21 08:00')]);

        return $ride;
    }

    private function sender(): SmsSender
    {
        $texter = new class($this->record(...)) implements TexterInterface {
            /** @param \Closure(SmsMessage): void $record */
            public function __construct(private readonly \Closure $record)
            {
            }

            public function send(MessageInterface $message): ?SentMessage
            {
                \assert($message instanceof SmsMessage);
                ($this->record)($message);

                return null;
            }

            public function supports(MessageInterface $message): bool
            {
                return true;
            }

            public function hasTransport(string $transportName): bool
            {
                return true;
            }

            public function __toString(): string
            {
                return 'test';
            }
        };

        return new SmsSender($texter, new NullLogger());
    }
}

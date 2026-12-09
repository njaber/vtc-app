<?php

declare(strict_types=1);

namespace App\Realtime;

use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\Ride;

final class RideTopics
{
    public const string ALL = 'rides';

    public static function customer(Customer $customer): string
    {
        return 'customers/'.$customer->getId().'/rides';
    }

    public static function driver(Driver $driver): string
    {
        return 'drivers/'.$driver->getId().'/rides';
    }

    /**
     * @return list<string>
     */
    public static function concerning(Ride $ride): array
    {
        $driver = $ride->getDriver();

        return [
            self::ALL,
            self::customer($ride->getCustomer()),
            ...(null === $driver ? [] : [self::driver($driver)]),
        ];
    }
}

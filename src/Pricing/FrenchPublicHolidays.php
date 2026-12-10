<?php

declare(strict_types=1);

namespace App\Pricing;

final class FrenchPublicHolidays
{
    private const array FIXED = ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25'];

    public static function isHoliday(\DateTimeImmutable $date): bool
    {
        $day = $date->format('m-d');
        if (\in_array($day, self::FIXED, true)) {
            return true;
        }

        $easter = self::easterSunday((int) $date->format('Y'));
        foreach (['+1 day', '+39 days', '+50 days'] as $offset) {
            if ($easter->modify($offset)->format('m-d') === $day) {
                return true;
            }
        }

        return false;
    }

    public static function easterSunday(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return new \DateTimeImmutable(\sprintf('%d-%02d-%02d', $year, $month, $day));
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

final class DateSql
{
    public static function timestamp(\DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s.uP');
    }

    /** @return array{\DateTimeImmutable, \DateTimeImmutable} */
    public static function utcMonth(\DateTimeImmutable $at): array
    {
        $first = $at->setTimezone(new \DateTimeZone('UTC'))->modify('first day of this month')->setTime(0, 0);

        return [$first, $first->modify('+1 month')];
    }
}

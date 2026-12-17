<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class PollTime
{
    public const ZONE = 'Europe/Kaliningrad';

    public static function local(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, self::ZONE)->utc();
    }

    public static function media(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->utc();
    }

    public static function show(?DateTimeInterface $value, string $format = 'd.m.Y H:i:s'): string
    {
        return $value === null ? '' : CarbonImmutable::instance($value)->setTimezone(self::ZONE)->format($format);
    }
}

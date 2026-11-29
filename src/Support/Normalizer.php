<?php

namespace Chinkhuu\HubConnector\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

final class Normalizer
{
    /**
     * Convert a database amount (integer, float or decimal string) to whole currency units.
     */
    public static function amount(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    /**
     * Convert a timestamp stored in the app timezone to an ISO 8601 UTC string.
     */
    public static function utc(DateTimeInterface|string|null $value, string $timezone): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $moment = $value instanceof DateTimeInterface
            ? Carbon::instance($value)
            : Carbon::parse($value, $timezone);

        return $moment->utc()->format('Y-m-d\TH:i:s\Z');
    }
}

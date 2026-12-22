<?php

namespace Skrynya\Laravel\Shortflake;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class Epoch
{
    public static function milliseconds(mixed $value): int
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Shortflake epoch must be an ISO-8601 date string.');
        }

        $utc = new DateTimeZone('UTC');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $utc);
            $format = 'Y-m-d';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:0\d|1[0-3]):[0-5]\d|[+-]14:00)$/D', $value)) {
            $value = str_ends_with($value, 'Z') ? substr($value, 0, -1).'+00:00' : $value;
            $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value, $utc);
            $format = 'Y-m-d\TH:i:sP';
        } else {
            throw new InvalidArgumentException('Use YYYY-MM-DD (UTC) or YYYY-MM-DDTHH:MM:SSZ with an explicit timezone.');
        }

        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] !== 0 || $errors['error_count'] !== 0))
            || $date->format($format) !== $value || $date->getTimestamp() < 0) {
            throw new InvalidArgumentException('Invalid or pre-1970 Shortflake epoch.');
        }

        return $date->getTimestamp() * 1000;
    }
}

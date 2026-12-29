<?php

declare(strict_types=1);

namespace Pepperfm\Flashboard\Support;

final class DateValue
{
    /**
     * @param array<string, mixed> $definition
     */
    public static function format(mixed $value, array $definition, ?string $defaultFormat = null): mixed
    {
        $format = $definition['format'] ?? config('flashboard.date_format') ?? $defaultFormat;
        if (!is_string($format) || $format === '') {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            $date = \DateTimeImmutable::createFromInterface($value);
        } elseif (is_string($value) && trim($value) !== '') {
            try {
                $date = new \DateTimeImmutable($value);
            } catch (\DateMalformedStringException) {
                return $value;
            }
        } else {
            return $value;
        }

        $timezone = $definition['timezone'] ?? config('flashboard.timezone');
        $calendarDate = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1;
        if (!$calendarDate && is_string($timezone) && $timezone !== '') {
            $date = $date->setTimezone(new \DateTimeZone($timezone));
        }

        return $date->format($format);
    }
}

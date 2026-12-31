<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

class EventTimezoneService
{
    public const STORAGE_TIMEZONE = 'UTC';

    public const USER_TIMEZONE = 'Asia/Kuala_Lumpur';

    public function fromLocalInput(?string $localDateTime): ?CarbonImmutable
    {
        if ($localDateTime === null || trim($localDateTime) === '') {
            return null;
        }

        $dateTime = CarbonImmutable::createFromFormat(
            '!Y-m-d\\TH:i',
            $localDateTime,
            self::USER_TIMEZONE,
        );

        if (! $dateTime instanceof CarbonImmutable) {
            throw new InvalidArgumentException('The local event datetime could not be parsed.');
        }

        return $dateTime->setTimezone(self::STORAGE_TIMEZONE);
    }

    public function toMalaysiaTime(?DateTimeInterface $dateTime): ?CarbonImmutable
    {
        return $dateTime === null
            ? null
            : CarbonImmutable::instance($dateTime)->setTimezone(self::USER_TIMEZONE);
    }

    public function toUtc(?DateTimeInterface $dateTime): ?CarbonImmutable
    {
        return $dateTime === null
            ? null
            : CarbonImmutable::instance($dateTime)->setTimezone(self::STORAGE_TIMEZONE);
    }

    public function formatForUser(?DateTimeInterface $dateTime, string $format): ?string
    {
        return $this->toMalaysiaTime($dateTime)?->format($format);
    }

    public function toUtcIso8601(?DateTimeInterface $dateTime): ?string
    {
        return $this->toUtc($dateTime)?->toIso8601String();
    }

    public function nowUtc(): CarbonImmutable
    {
        return CarbonImmutable::now(self::STORAGE_TIMEZONE);
    }

    public function nowMalaysiaTime(): CarbonImmutable
    {
        return CarbonImmutable::now(self::USER_TIMEZONE);
    }

    public function malaysiaDateStartAsUtc(string $date): CarbonImmutable
    {
        return $this->parseMalaysiaDate($date)->startOfDay()->setTimezone(self::STORAGE_TIMEZONE);
    }

    public function malaysiaDateEndExclusiveAsUtc(string $date): CarbonImmutable
    {
        return $this->parseMalaysiaDate($date)->startOfDay()->addDay()->setTimezone(self::STORAGE_TIMEZONE);
    }

    private function parseMalaysiaDate(string $date): CarbonImmutable
    {
        $dateTime = CarbonImmutable::createFromFormat('!Y-m-d', $date, self::USER_TIMEZONE);

        if (! $dateTime instanceof CarbonImmutable) {
            throw new InvalidArgumentException('The Malaysia calendar date could not be parsed.');
        }

        return $dateTime;
    }
}

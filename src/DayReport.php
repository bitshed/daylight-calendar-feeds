<?php

declare(strict_types=1);

namespace Bitshed\Daylight;

use DateTimeImmutable;

/**
 * Sun times for one location on one local calendar day.
 *
 * Sunrise or sunset is null when it does not happen during the day. Both are
 * null in polar day (daylight is the whole day) and polar night (daylight is
 * zero). Around those seasons a day can have only one of them, or a sunset in
 * the small hours before its sunrise.
 */
final readonly class DayReport
{
    public function __construct(
        public Location $location,
        public DateTimeImmutable $date,
        public ?DateTimeImmutable $sunrise,
        public ?DateTimeImmutable $sunset,
        public int $daylightSeconds,
        public int $gainedSeconds,
        public DateTimeImmutable $solstice,
    ) {
    }

    /**
     * The timezone abbreviation in force on this day, such as GMT or BST.
     */
    public function timezoneAbbreviation(): string
    {
        return $this->date->setTime(12, 0)->format('T');
    }
}

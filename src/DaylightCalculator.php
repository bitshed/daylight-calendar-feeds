<?php

declare(strict_types=1);

namespace Bitshed\Daylight;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Works out sunrise, sunset and daylight for a location, and how much daylight
 * has been gained since the most recent winter solstice there.
 *
 * Sunrise and sunset are the moments the sun's top edge crosses a level,
 * unobstructed horizon under a standard atmosphere. They are found by following
 * the sun through the local calendar day, so they always belong to that day.
 *
 * "Gained" is measured from the shortest day at the solstice: the day the
 * solstice falls on locally, or the day either side if that is shorter. Both
 * figures come from the same model, so they agree to the second.
 */
final class DaylightCalculator
{
    /** Seconds between altitude samples when looking for horizon crossings. */
    private const SCAN_STEP = 120;

    /** @var array<string, array{DateTimeImmutable, int}> */
    private array $shortestDays = [];

    /**
     * The calendar date of $day, as written, is taken as the local date at the
     * location; its time and timezone are ignored.
     */
    public function report(Location $location, DateTimeImmutable $day): DayReport
    {
        $day = $this->localMidnight($location, $day);
        [$sunrise, $sunset, $daylight] = $this->sunTimes($location, $day);
        [$solstice, $shortest] = $this->mostRecentSolstice($location, $day);

        return new DayReport(
            location: $location,
            date: $day,
            sunrise: $sunrise,
            sunset: $sunset,
            daylightSeconds: $daylight,
            gainedSeconds: $daylight - $shortest,
            solstice: $solstice,
        );
    }

    /**
     * The first sunrise and last sunset of the local day, and the total time
     * the sun spends above the horizon during it.
     *
     * @return array{?DateTimeImmutable, ?DateTimeImmutable, int}
     */
    private function sunTimes(Location $location, DateTimeImmutable $day): array
    {
        $start = $day->getTimestamp();
        $end = $day->modify('+1 day')->getTimestamp();
        $isUp = static fn (float $timestamp): bool => SolarPosition::altitude(
            $timestamp,
            $location->latitude,
            $location->longitude,
        ) > SolarPosition::HORIZON_ALTITUDE;

        $sunrise = null;
        $sunset = null;
        $daylight = 0;
        $up = $isUp($start);
        $upSince = $start;

        for ($from = $start; $from < $end; $from = $to) {
            $to = min($from + self::SCAN_STEP, $end);

            if ($isUp($to) === $up) {
                continue;
            }

            $crossing = $this->crossing($isUp, $from, $to);

            if ($up) {
                $sunset = $crossing;
                $daylight += $crossing - $upSince;
            } else {
                $sunrise ??= $crossing;
                $upSince = $crossing;
            }

            $up = !$up;
        }

        if ($up) {
            $daylight += $end - $upSince;
        }

        return [
            $sunrise === null ? null : $this->localTime($location, $sunrise),
            $sunset === null ? null : $this->localTime($location, $sunset),
            $daylight,
        ];
    }

    /**
     * Narrows a change of state between two timestamps down to the second.
     *
     * @param callable(float): bool $state
     */
    private function crossing(callable $state, float $from, float $to): int
    {
        $before = $state($from);

        while ($to - $from > 0.1) {
            $middle = ($from + $to) / 2;

            if ($state($middle) === $before) {
                $from = $middle;
            } else {
                $to = $middle;
            }
        }

        return (int) round($to);
    }

    /**
     * @return array{DateTimeImmutable, int}
     */
    private function mostRecentSolstice(Location $location, DateTimeImmutable $day): array
    {
        $year = (int) $day->format('Y');
        $solstice = $this->shortestDay($location, $year);

        if ($solstice[0] > $day) {
            $solstice = $this->shortestDay($location, $year - 1);
        }

        return $solstice;
    }

    /**
     * @return array{DateTimeImmutable, int}
     */
    private function shortestDay(Location $location, int $year): array
    {
        $key = implode(':', [
            $location->slug,
            $location->latitude,
            $location->longitude,
            $location->timezone->getName(),
            $year,
        ]);

        if (isset($this->shortestDays[$key])) {
            return $this->shortestDays[$key];
        }

        $solstice = $this->localMidnight(
            $location,
            $this->localTime($location, $this->winterSolstice($location, $year)),
        );
        $shortest = [$solstice, $this->sunTimes($location, $solstice)[2]];

        // The solstice day wins a tie, so the day either side must be strictly shorter.
        foreach (['-1 day', '+1 day'] as $offset) {
            $day = $solstice->modify($offset);
            $daylight = $this->sunTimes($location, $day)[2];

            if ($daylight < $shortest[1]) {
                $shortest = [$day, $daylight];
            }
        }

        return $this->shortestDays[$key] = $shortest;
    }

    /**
     * The instant of the winter solstice: December in the north, June in the south.
     */
    private function winterSolstice(Location $location, int $year): int
    {
        [$month, $longitude] = $location->isSouthernHemisphere() ? [6, 90.0] : [12, 270.0];
        $utc = new DateTimeZone('UTC');
        $from = (new DateTimeImmutable('now', $utc))->setDate($year, $month, 15)->setTime(0, 0)->getTimestamp();
        $to = (new DateTimeImmutable('now', $utc))->setDate($year, $month, 28)->setTime(0, 0)->getTimestamp();

        return $this->crossing(
            static fn (float $timestamp): bool => SolarPosition::apparentLongitude($timestamp) >= $longitude,
            $from,
            $to,
        );
    }

    private function localMidnight(Location $location, DateTimeImmutable $day): DateTimeImmutable
    {
        return (new DateTimeImmutable($day->format('Y-m-d'), $location->timezone))->setTime(0, 0);
    }

    private function localTime(Location $location, int $timestamp): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $timestamp))->setTimezone($location->timezone);
    }
}

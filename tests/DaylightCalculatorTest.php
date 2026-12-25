<?php

declare(strict_types=1);

use Bitshed\Daylight\DaylightCalculator;

beforeEach(function (): void {
    $this->calculator = new DaylightCalculator();
});

it('matches published sun times for London to within a minute', function (): void {
    // Published figures for 27 September 2026: sunrise 06:55, sunset 18:48 BST.
    $report = $this->calculator->report(location(), new DateTimeImmutable('2026-09-27'));
    $expected = static fn (string $time): int => (new DateTimeImmutable('2026-09-27 ' . $time, location()->timezone))
        ->getTimestamp();

    expect(abs($report->sunrise?->getTimestamp() - $expected('06:55')))->toBeLessThanOrEqual(60)
        ->and(abs($report->sunset?->getTimestamp() - $expected('18:48')))->toBeLessThanOrEqual(60)
        ->and($report->daylightSeconds)->toBe($report->sunset?->getTimestamp() - $report->sunrise?->getTimestamp());
});

it('agrees with the NOAA solar equations to within a few seconds', function (
    string $slug,
    float $latitude,
    float $longitude,
    string $timezone,
    string $date,
    string $sunrise,
    string $sunset,
): void {
    // Reference times computed separately from the NOAA solar calculator equations.
    $place = location($slug, $latitude, $longitude, $timezone);
    $report = $this->calculator->report($place, new DateTimeImmutable($date));
    $expected = static fn (string $time): int => (new DateTimeImmutable($date . ' ' . $time, $place->timezone))
        ->getTimestamp();

    expect(abs($report->sunrise?->getTimestamp() - $expected($sunrise)))->toBeLessThanOrEqual(5)
        ->and(abs($report->sunset?->getTimestamp() - $expected($sunset)))->toBeLessThanOrEqual(5)
        ->and($report->sunrise?->format('Y-m-d'))->toBe($date)
        ->and($report->sunset?->format('Y-m-d'))->toBe($date);
})->with([
    'London, winter solstice' => ['london', 51.5072, -0.1276, 'Europe/London', '2026-12-21', '08:03:45', '15:53:25'],
    'London, spring equinox' => ['london', 51.5072, -0.1276, 'Europe/London', '2027-03-20', '06:03:55', '18:13:07'],
    'London, summer solstice' => ['london', 51.5072, -0.1276, 'Europe/London', '2027-06-21', '04:43:03', '21:21:32'],
    'Glasgow, April' => ['glasgow', 55.8642, -4.2518, 'Europe/London', '2027-04-21', '05:57:45', '20:35:07'],
    // Local noon here is still the previous day in UTC.
    'Auckland, UTC+13' => ['auckland', -36.8485, 174.7633, 'Pacific/Auckland', '2027-03-20', '07:23:14', '19:33:23'],
]);

it('gives the same answer whatever PHP\'s default timezone is', function (): void {
    $default = date_default_timezone_get();
    $reports = [];

    foreach (['UTC', 'Pacific/Kiritimati', 'Pacific/Pago_Pago'] as $timezone) {
        date_default_timezone_set($timezone);
        $reports[] = (new DaylightCalculator())->report(location(), new DateTimeImmutable('2026-09-27'));
    }

    date_default_timezone_set($default);

    expect($reports[1])->toEqual($reports[0])
        ->and($reports[2])->toEqual($reports[0]);
});

it('reports zero gained on the winter solstice itself', function (): void {
    $report = $this->calculator->report(location(), new DateTimeImmutable('2025-12-21'));

    expect($report->gainedSeconds)->toBe(0)
        ->and($report->solstice->format('Y-m-d'))->toBe('2025-12-21');
});

it('measures from the previous year until this year\'s solstice has passed', function (): void {
    expect($this->calculator->report(location(), new DateTimeImmutable('2026-12-20'))->solstice->format('Y-m-d'))
        ->toBe('2025-12-21')
        ->and($this->calculator->report(location(), new DateTimeImmutable('2026-12-25'))->solstice->format('Y-m-d'))
        ->toBe('2026-12-21');
});

it('never reports negative gain away from the equator', function (): void {
    $day = new DateTimeImmutable('2026-01-01');

    for ($i = 0; $i < 366; $i++) {
        expect($this->calculator->report(location(), $day->modify("+{$i} days"))->gainedSeconds)
            ->toBeGreaterThanOrEqual(0);
    }
});

it('lets gain go negative at the equator, where the equinoxes are the shortest days', function (): void {
    $report = $this->calculator->report(location('equator', 0.0, 0.0, 'UTC'), new DateTimeImmutable('2027-03-20'));

    expect($report->gainedSeconds)->toBeLessThan(0);
});

it('uses the June solstice in the southern hemisphere', function (): void {
    $sydney = location('sydney', -33.8688, 151.2093, 'Australia/Sydney');
    $report = $this->calculator->report($sydney, new DateTimeImmutable('2026-09-27'));

    expect($report->solstice->format('m'))->toBe('06')
        ->and($report->gainedSeconds)->toBeGreaterThan(0)
        ->and($report->timezoneAbbreviation())->toBe('AEST');
});

it('handles polar night and midnight sun', function (): void {
    $tromso = location('tromso', 69.6492, 18.9553, 'Europe/Oslo');
    $night = $this->calculator->report($tromso, new DateTimeImmutable('2026-12-21'));
    $day = $this->calculator->report($tromso, new DateTimeImmutable('2026-06-21'));

    expect($night->sunrise)->toBeNull()
        ->and($night->daylightSeconds)->toBe(0)
        ->and($day->sunrise)->toBeNull()
        ->and($day->daylightSeconds)->toBe(86400)
        ->and($day->gainedSeconds)->toBe(86400);
});

it('counts only the daylight inside the day as midnight sun approaches', function (): void {
    // On this day in Tromsø the sun sets just after midnight and rises again
    // before one, then stays up.
    $tromso = location('tromso', 69.6492, 18.9553, 'Europe/Oslo');
    $report = $this->calculator->report($tromso, new DateTimeImmutable('2027-05-18'));
    $dark = $report->sunrise?->getTimestamp() - $report->sunset?->getTimestamp();

    expect($report->sunset?->format('Y-m-d H'))->toBe('2027-05-18 00')
        ->and($dark)->toBeGreaterThan(0)
        ->and($report->daylightSeconds)->toBe(86400 - $dark);
});

it('switches timezone abbreviation across the clock change', function (): void {
    expect($this->calculator->report(location(), new DateTimeImmutable('2026-03-28'))->timezoneAbbreviation())
        ->toBe('GMT')
        ->and($this->calculator->report(location(), new DateTimeImmutable('2026-03-29'))->timezoneAbbreviation())
        ->toBe('BST');
});

it('takes the calendar date as written, whatever timezone the input is in', function (): void {
    $sydney = location('sydney', -33.8688, 151.2093, 'Australia/Sydney');
    $report = $this->calculator->report(
        $sydney,
        new DateTimeImmutable('2026-09-28 09:30', new DateTimeZone('Australia/Sydney')),
    );

    expect($report->date->format('Y-m-d'))->toBe('2026-09-28')
        ->and($report->sunrise?->format('Y-m-d'))->toBe('2026-09-28');
});

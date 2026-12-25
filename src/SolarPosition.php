<?php

declare(strict_types=1);

namespace Bitshed\Daylight;

/**
 * Where the sun is at a given instant, from the low-precision solar theory in
 * Meeus, "Astronomical Algorithms" (the same equations as the NOAA solar
 * calculator). Good to about 0.01 degrees, which is a few seconds of time at
 * sunrise and sunset.
 */
final class SolarPosition
{
    /**
     * Altitude of the sun's centre when its top edge touches a level horizon:
     * 34 arcminutes of refraction plus a 16 arcminute radius, the convention
     * almanacs use.
     */
    public const HORIZON_ALTITUDE = -0.8333;

    private const UNIX_EPOCH_JULIAN_DAY = 2440587.5;

    private const J2000_JULIAN_DAY = 2451545.0;

    /**
     * Altitude of the sun's centre above the horizon, in degrees, ignoring
     * refraction.
     */
    public static function altitude(float $timestamp, float $latitude, float $longitude): float
    {
        [$days, $centuries, $apparentLongitude, $obliquity, $node] = self::ecliptic($timestamp);

        $rightAscension = atan2(cos($obliquity) * sin($apparentLongitude), cos($apparentLongitude));
        $declination = asin(sin($obliquity) * sin($apparentLongitude));

        // Greenwich apparent sidereal time, in degrees.
        $siderealTime = 280.46061837 + 360.98564736629 * $days + 0.000387933 * $centuries ** 2
            - (17.2 / 3600) * sin($node) * cos($obliquity);
        $hourAngle = deg2rad($siderealTime + $longitude) - $rightAscension;
        $latitude = deg2rad($latitude);

        return rad2deg(asin(
            sin($latitude) * sin($declination) + cos($latitude) * cos($declination) * cos($hourAngle),
        ));
    }

    /**
     * The sun's apparent ecliptic longitude in degrees, from 0 to 360. It is
     * 90 at the June solstice and 270 at the December solstice.
     */
    public static function apparentLongitude(float $timestamp): float
    {
        return fmod(fmod(rad2deg(self::ecliptic($timestamp)[2]), 360.0) + 360.0, 360.0);
    }

    /**
     * @return array{float, float, float, float, float} Days and Julian centuries
     *     since J2000, then apparent longitude, obliquity and the moon's
     *     ascending node, all in radians.
     */
    private static function ecliptic(float $timestamp): array
    {
        $days = $timestamp / 86400 + self::UNIX_EPOCH_JULIAN_DAY - self::J2000_JULIAN_DAY;
        $centuries = $days / 36525;

        $meanLongitude = 280.46646 + 36000.76983 * $centuries + 0.0003032 * $centuries ** 2;
        $meanAnomaly = deg2rad(357.52911 + 35999.05029 * $centuries - 0.0001537 * $centuries ** 2);
        $equationOfCentre = (1.914602 - 0.004817 * $centuries - 0.000014 * $centuries ** 2) * sin($meanAnomaly)
            + (0.019993 - 0.000101 * $centuries) * sin(2 * $meanAnomaly)
            + 0.000289 * sin(3 * $meanAnomaly);
        $node = deg2rad(125.04 - 1934.136 * $centuries);

        // Corrected for nutation and aberration.
        $apparentLongitude = deg2rad($meanLongitude + $equationOfCentre - 0.00569 - 0.00478 * sin($node));
        $obliquity = deg2rad(
            23 + 26 / 60 + 21.448 / 3600 - 46.8150 / 3600 * $centuries + 0.00256 * cos($node),
        );

        return [$days, $centuries, $apparentLongitude, $obliquity, $node];
    }
}

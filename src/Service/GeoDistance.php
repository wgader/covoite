<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Distance "a vol d'oiseau" entre deux points GPS (formule de haversine).
 */
final class GeoDistance
{
    private const int EARTH_RADIUS_KM = 6371;

    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}

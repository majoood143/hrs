<?php

namespace App\Support\Maps;

use Illuminate\Http\Request;

/** How far a place is from the person searching (`lat`/`lng` on the request). */
class Distance
{
    /** Great-circle distance in km (haversine). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** "4.2 km", or metres under 1 km (rounded to 50, at least 50), in the current language. */
    public static function label(float $km): string
    {
        if ($km < 1) {
            return __('api.distance.m', ['n' => max(50, (int) round($km * 1000 / 50) * 50)]);
        }

        return __('api.distance.km', ['n' => number_format($km, 1, '.', '')]);
    }

    /** @return array{float, float}|null the searching person's point, when both are valid numbers */
    public static function fromRequest(Request $request): ?array
    {
        $lat = $request->query('lat');
        $lng = $request->query('lng');

        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return [(float) $lat, (float) $lng];
    }

    /** @return array{distance_km: float|null, distance: string|null} for a place with `latitude`/`longitude` */
    public static function fields(?array $near, mixed $latitude, mixed $longitude): array
    {
        if ($near === null || $latitude === null || $longitude === null) {
            return ['distance_km' => null, 'distance' => null];
        }

        $km = self::km($near[0], $near[1], (float) $latitude, (float) $longitude);

        return ['distance_km' => round($km, 1), 'distance' => self::label($km)];
    }
}

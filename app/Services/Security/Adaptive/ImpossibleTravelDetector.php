<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

use Carbon\CarbonInterface;

/**
 * Flags physically implausible movement between two points vs elapsed time.
 */
final class ImpossibleTravelDetector
{
    /**
     * @param  array{lat:float,lng:float}|null  $from
     * @param  array{lat:float,lng:float}|null  $to
     * @return array{flagged: bool, km: float|null, implied_kmh: float|null, min_hours: float}
     */
    public function evaluate(
        ?array $from,
        ?array $to,
        ?CarbonInterface $fromTime,
        ?CarbonInterface $toTime,
    ): array {
        if ($from === null || $to === null || $fromTime === null || $toTime === null) {
            return ['flagged' => false, 'km' => null, 'implied_kmh' => null, 'min_hours' => 0.0];
        }

        if (! isset($from['lat'], $from['lng'], $to['lat'], $to['lng'])) {
            return ['flagged' => false, 'km' => null, 'implied_kmh' => null, 'min_hours' => 0.0];
        }

        $hours = max(
            (float) config('security_adaptive.impossible_travel_min_hours', 0.05),
            $toTime->diffInSeconds($fromTime, true) / 3600.0
        );

        $km = $this->haversineKm((float) $from['lat'], (float) $from['lng'], (float) $to['lat'], (float) $to['lng']);
        $impliedKmh = $hours > 0 ? $km / $hours : 0.0;
        $maxKmh = (float) config('security_adaptive.impossible_travel_max_kmh', 900);

        $flagged = $impliedKmh > $maxKmh && $km > 50;

        return [
            'flagged' => $flagged,
            'km' => round($km, 2),
            'implied_kmh' => round($impliedKmh, 2),
            'min_hours' => $hours,
        ];
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }
}

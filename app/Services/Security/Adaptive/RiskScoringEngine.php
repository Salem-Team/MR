<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

/**
 * Combines weighted signals into a 0–100 score and low/medium/high band.
 */
final class RiskScoringEngine
{
    public function score(array $signals): RiskAssessment
    {
        $score = 0;
        foreach ($signals as $k => $v) {
            if ($v !== true && $v !== 1) {
                continue;
            }
            $score += match ($k) {
                'ip_changed' => (int) config('security_adaptive.weight_ip_change', 18),
                'country_changed' => (int) config('security_adaptive.weight_country_change', 35),
                'ua_changed' => (int) config('security_adaptive.weight_ua_change', 15),
                'request_rate_abuse' => (int) config('security_adaptive.weight_request_rate', 22),
                'refresh_replay' => (int) config('security_adaptive.weight_refresh_replay', 50),
                'impossible_travel' => (int) config('security_adaptive.weight_impossible_travel', 40),
                default => 0,
            };
        }

        $score = min(100, $score);

        $lowMax = (int) config('security_adaptive.band_low_max', 39);
        $medMax = (int) config('security_adaptive.band_medium_max', 69);

        $band = $score <= $lowMax ? RiskBand::Low : ($score <= $medMax ? RiskBand::Medium : RiskBand::High);

        return new RiskAssessment($score, $band, $signals);
    }
}

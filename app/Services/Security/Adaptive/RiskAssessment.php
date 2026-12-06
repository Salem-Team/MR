<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

final class RiskAssessment
{
    /**
     * @param  array<string, mixed>  $signals
     */
    public function __construct(
        public readonly int $score,
        public readonly RiskBand $band,
        public readonly array $signals,
    ) {}

    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'band' => $this->band->value,
            'signals' => $this->signals,
        ];
    }
}

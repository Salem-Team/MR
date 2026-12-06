<?php

declare(strict_types=1);

namespace App\Services\Security\Adaptive;

enum RiskBand: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}

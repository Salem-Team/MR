<?php

namespace App\Services;

use App\Contracts\StockAvailability;

class NullStockAvailability implements StockAvailability
{
    public function availableQty(string $name, ?string $unit, int $tenantId): ?float
    {
        return null;
    }
}

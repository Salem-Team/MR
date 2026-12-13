<?php

namespace App\Contracts;

/** مصدر "متوفر ولا لا" (المخزون، موديول لاحق). null = غير معروف فيُدخل يدوياً. */
interface StockAvailability
{
    public function availableQty(string $name, ?string $unit, int $tenantId, ?int $warehouseId = null): ?float;
}

<?php

namespace App\Observers;

use App\Models\InventoryItem;

class InventoryItemObserver
{
    /**
     * Ensure quantity never goes negative (data integrity).
     */
    public function saving(InventoryItem $item): void
    {
        if (isset($item->quantity) && $item->quantity < 0) {
            $item->quantity = 0;
        }
    }
}

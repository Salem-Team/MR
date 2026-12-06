<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\ModuleSetting;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LowStockThresholdTest extends TestCase
{
    private function seedItems(): void
    {
        foreach ([0 => 'a', 5 => 'b', 6 => 'c', 50 => 'd'] as $qty => $name) {
            InventoryItem::create(['name' => $name, 'quantity' => $qty]);
        }
    }

    #[Test]
    public function null_threshold_flags_nothing(): void
    {
        $this->seedItems();

        $this->assertNull(InventoryItem::lowStockThreshold());
        $this->assertSame(0, InventoryItem::lowStock()->count());
        $this->assertFalse(InventoryItem::where('name', 'a')->first()->is_low_stock);
    }

    #[Test]
    public function threshold_flags_items_at_or_below(): void
    {
        $this->seedItems();
        ModuleSetting::set('inventory.low_stock_threshold', 5);

        $this->assertEqualsCanonicalizing(['a', 'b'], InventoryItem::lowStock()->pluck('name')->all());
        $this->assertTrue(InventoryItem::where('name', 'b')->first()->is_low_stock);
        $this->assertFalse(InventoryItem::where('name', 'c')->first()->is_low_stock);
    }
}

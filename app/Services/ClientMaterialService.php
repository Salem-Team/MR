<?php

namespace App\Services;

use App\Contracts\StockAvailability;
use App\Models\Client;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ClientMaterialService
{
    public function dataFrom(array $input, StockAvailability $stock, Client $client, int $delivered = 0): array
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'spec' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit' => ['required', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:1000'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $client->tenant_id)->where('is_active', true)->whereNull('deleted_at')],
        ])->validate();

        // المخزون وحده يحدد المتاح والحالة؛ صنف غير موجود = غير متوفر.
        $qty = $stock->availableQty($data['name'], $data['unit'], (int) $client->tenant_id, isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null) ?? 0;
        $data['available_qty'] = min($qty + $delivered, (float) $data['quantity']); // المسلَّم للعميل متوفر له
        $data['availability'] = $data['available_qty'] <= 0 ? 'unavailable' : ($data['available_qty'] >= $data['quantity'] ? 'available' : 'partial');

        return $data;
    }
}

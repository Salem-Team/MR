<?php

namespace App\Services;

use App\Contracts\StockAvailability;
use App\Models\Client;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ClientMaterialService
{
    public function dataFrom(array $input, StockAvailability $stock, Client $client): array
    {
        $partial = ($input['availability'] ?? null) === 'partial';
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'spec' => ['nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit' => ['required', 'string', 'max:50'],
            'availability' => ['required', 'in:available,partial,unavailable'],
            'available_qty' => [Rule::requiredIf($partial), 'nullable', 'numeric', 'min:0', ...($partial ? ['gt:0', 'lt:quantity'] : [])],
            'note' => ['nullable', 'string', 'max:1000'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('tenant_id', $client->tenant_id)->where('is_active', true)],
        ])->validate();

        // المخزون لو مربوط يحدد الكمية المتاحة والحالة، وإلا تُدخل يدوياً.
        $qty = $stock->availableQty($data['name'], $data['unit'], (int) $client->tenant_id, isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null);
        if ($qty !== null) {
            $data['available_qty'] = min($qty, (float) $data['quantity']);
            $data['availability'] = $data['available_qty'] <= 0 ? 'unavailable' : ($data['available_qty'] >= $data['quantity'] ? 'available' : 'partial');
        }

        $data['available_qty'] = match ($data['availability']) {
            'available' => $data['quantity'],
            'unavailable' => 0,
            default => $data['available_qty'],
        };

        return $data;
    }
}

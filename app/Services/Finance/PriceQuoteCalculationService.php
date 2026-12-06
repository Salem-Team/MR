<?php

namespace App\Services\Finance;

/**
 * حسابات جدول بنود عرض السعر: دعم أعمدة ديناميكية + ضريبة على المستند أو لكل بند.
 */
class PriceQuoteCalculationService
{
    /**
     * @return list<array{key: string, label: string, kind: string, role: string}>
     */
    public static function defaultColumns(): array
    {
        return [
            ['key' => 'description', 'label' => 'البند / الوصف', 'kind' => 'text', 'role' => 'none'],
            ['key' => 'unit', 'label' => 'الوحدة', 'kind' => 'text', 'role' => 'none'],
            ['key' => 'quantity', 'label' => 'الكمية', 'kind' => 'number', 'role' => 'qty'],
            ['key' => 'rate', 'label' => 'سعر الوحدة', 'kind' => 'currency', 'role' => 'unit_price'],
            ['key' => 'amount', 'label' => 'المبلغ', 'kind' => 'currency', 'role' => 'line_total'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>|null  $columns
     * @param  list<array<string, mixed>>  $items
     * @return array{items: list<array<string, mixed>>, subtotal: float, tax_amount: float, total: float}
     */
    public function compute(
        ?array $columns,
        array $items,
        bool $taxEnabled,
        string $taxMode,
        float $documentTaxRate,
    ): array {
        if ($columns === null || $columns === []) {
            return $this->computeLegacy($items, $taxEnabled, $taxMode, $documentTaxRate);
        }

        $cols = $this->normalizeColumns($columns);
        $qtyKey = $this->roleKey($cols, 'qty');
        $unitKey = $this->roleKey($cols, 'unit_price');
        $lineTotalKey = $this->roleKey($cols, 'line_total') ?? 'amount';
        $lineTaxKey = $this->roleKey($cols, 'line_tax');

        $normalizedItems = [];
        $subtotal = 0.0;
        $lineTaxSum = 0.0;

        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $qty = $qtyKey !== null ? (float) ($row[$qtyKey] ?? 0) : 0.0;
            $rate = $unitKey !== null ? (float) ($row[$unitKey] ?? 0) : 0.0;
            $line = round($qty * $rate, self::dp());
            $row[$lineTotalKey] = $line;
            $subtotal += $line;

            if ($taxEnabled && $taxMode === 'per_line' && $lineTaxKey !== null) {
                $ltr = (float) ($row[$lineTaxKey] ?? 0);
                $lineTaxSum += round($line * ($ltr / 100), self::dp());
            }
            $normalizedItems[] = $row;
        }

        $taxAmount = 0.0;
        if ($taxEnabled) {
            if ($taxMode === 'document') {
                $taxAmount = round($subtotal * ($documentTaxRate / 100), self::dp());
            } elseif ($taxMode === 'per_line') {
                $taxAmount = round($lineTaxSum, self::dp());
            }
        }

        $total = round($subtotal + $taxAmount, self::dp());

        return [
            'items' => $normalizedItems,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total' => $total,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{items: list<array<string, mixed>>, subtotal: float, tax_amount: float, total: float}
     */
    private function computeLegacy(array $items, bool $taxEnabled, string $taxMode, float $documentTaxRate): array
    {
        $normalized = [];
        $subtotal = 0.0;

        foreach ($items as $row) {
            if (! is_array($row)) {
                continue;
            }
            $q = (float) ($row['quantity'] ?? 0);
            $r = (float) ($row['rate'] ?? 0);
            $amt = round($q * $r, self::dp());
            $row['amount'] = $amt;
            $subtotal += $amt;
            $normalized[] = $row;
        }

        $taxAmount = 0.0;
        if ($taxEnabled) {
            if ($taxMode === 'document') {
                $taxAmount = round($subtotal * ($documentTaxRate / 100), self::dp());
            } elseif ($taxMode === 'per_line') {
                foreach ($normalized as $row) {
                    $ltr = (float) ($row['line_tax_rate'] ?? 0);
                    $taxAmount += round((float) ($row['amount'] ?? 0) * ($ltr / 100), self::dp());
                }
                $taxAmount = round($taxAmount, self::dp());
            }
        }

        return [
            'items' => $normalized,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total' => round($subtotal + $taxAmount, self::dp()),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @return list<array<string, mixed>>
     */
    private function normalizeColumns(array $columns): array
    {
        $out = [];
        foreach ($columns as $c) {
            if (! is_array($c) || empty($c['key'])) {
                continue;
            }
            $out[] = [
                'key' => (string) $c['key'],
                'label' => (string) ($c['label'] ?? $c['key']),
                'kind' => (string) ($c['kind'] ?? 'text'),
                'role' => (string) ($c['role'] ?? 'none'),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     */
    private function roleKey(array $columns, string $role): ?string
    {
        foreach ($columns as $c) {
            if (($c['role'] ?? 'none') === $role) {
                return $c['key'];
            }
        }

        return null;
    }

    private static function dp(): int
    {
        return (int) \App\Models\ModuleSetting::get('accounting.decimal_places', 2);
    }
}

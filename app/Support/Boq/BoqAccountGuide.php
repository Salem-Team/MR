<?php

namespace App\Support\Boq;

use App\Models\ModuleSetting;

/** Account-guide template for BOQs, editable in system settings (module "boq_guide"). */
class BoqAccountGuide
{
    /** @return list<array{trade: string, items: list<string>}> */
    public static function trades(): array
    {
        $trades = [];
        foreach (self::lines('boq_guide.template') as $line) {
            if (str_starts_with($line, '-')) {
                if ($trades) {
                    $trades[count($trades) - 1]['items'][] = trim(ltrim($line, '-'));
                }
            } else {
                $trades[] = ['trade' => $line, 'items' => []];
            }
        }

        return $trades;
    }

    /** @return list<string> */
    public static function expenseTypes(): array
    {
        return self::lines('boq_guide.expense_types');
    }

    /** @return list<string> */
    public static function sources(): array
    {
        return self::lines('boq_guide.sources');
    }

    /** @return list<string> */
    private static function lines(string $key): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) ModuleSetting::get($key, '')))));
    }
}

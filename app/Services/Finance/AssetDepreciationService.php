<?php

namespace App\Services\Finance;

use App\Models\Asset;
use App\Models\AssetDepreciation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** إهلاك شهري: Dr مصروف الإهلاك (5500) / Cr مجمع الإهلاك (1590). */
class AssetDepreciationService extends AutoPostingService
{
    public const METHODS = ['straight_line' => 'القسط الثابت', 'declining_balance' => 'القسط المتناقص'];

    /** قيمة قسط الفترة (Y-m)؛ صفر = لا شيء يُسجَّل. */
    public function amountFor(Asset $asset, string $period): float
    {
        $end = Carbon::createFromFormat('!Y-m', $period)->endOfMonth();
        if (! $asset->depreciation_method || ! $asset->useful_life_months || ! $asset->purchase_price
            || ! $asset->depreciation_start_date || $asset->depreciation_start_date->gt($end)) {
            return 0;
        }
        $cost = (float) $asset->purchase_price + (float) $asset->additions()->whereDate('added_on', '<=', $end)->sum('amount');
        $posted = (float) $asset->depreciations()->sum('amount');
        $left = max($asset->useful_life_months - $asset->depreciations()->count(), 1);
        $remaining = round($cost - $posted - (float) $asset->scrap_value, 2);
        if ($remaining <= 0) {
            return 0;
        }
        if ($left === 1) {
            return $remaining;
        }
        // المتناقص: ضعف القسط الثابت على القيمة الدفترية، وآخر شهر يأخذ الباقي حتى قيمة الخردة
        $amount = $asset->depreciation_method === 'declining_balance'
            ? ($cost - $posted) * 2 / $asset->useful_life_months
            : $remaining / $left;

        return round(min($amount, $remaining), 2);
    }

    /** يُسجّل قسط الفترة لكل الأصول المستحقة؛ المسجَّل سابقاً يُتخطى. */
    public function run(string $period): int
    {
        return DB::transaction(function () use ($period) {
            $date = Carbon::createFromFormat('!Y-m', $period)->endOfMonth()->min(now());
            $count = 0;
            $assets = Asset::query()->whereNotNull('depreciation_method')->whereNotIn('status', ['retired', 'broken'])
                ->whereDoesntHave('depreciations', fn ($q) => $q->where('period', $period))
                ->with('inventoryItem')->lockForUpdate()->get();
            foreach ($assets as $asset) {
                $amount = $this->amountFor($asset, $period);
                if ($amount <= 0) {
                    continue;
                }
                $tid = $this->tenantIdFromModel($asset) ?? $this->resolveFinanceTenantId();
                $row = AssetDepreciation::create(['asset_id' => $asset->id, 'period' => $period, 'amount' => $amount]);
                $entry = $this->postPair([
                    'tenant_id' => $tid, 'entry_date' => $date, 'reference_type' => AssetDepreciation::class, 'reference_id' => $row->id,
                    'description' => "إهلاك {$period} - {$asset->asset_tag} {$asset->inventoryItem?->name}", 'narration' => 'قيد تلقائي من إهلاك الأصول',
                ],
                    $this->accountOrCreate($tid, 'expenses', '5500', 'مصروف إهلاك الأصول'),
                    $this->accountOrCreate($tid, 'assets', '1590', 'مجمع إهلاك الأصول'),
                    $amount);
                $row->update(['journal_entry_id' => $entry->id]);
                $count++;
            }

            return $count;
        });
    }
}
